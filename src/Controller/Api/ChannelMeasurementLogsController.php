<?php
/*
 Copyright (C) AC SOFTWARE SP. Z O.O.

 This program is free software; you can redistribute it and/or
 modify it under the terms of the GNU General Public License
 as published by the Free Software Foundation; either version 2
 of the License, or (at your option) any later version.
 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU General Public License for more details.
 You should have received a copy of the GNU General Public License
 along with this program; if not, write to the Free Software
 Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA  02111-1307, USA.
 */

namespace App\Controller\Api;

use App\Entity\Main\IODeviceChannel;
use App\Entity\MeasurementLogs\ElectricityMeterCurrentLogItem;
use App\Entity\MeasurementLogs\ElectricityMeterLogItem;
use App\Entity\MeasurementLogs\ElectricityMeterPowerActiveLogItem;
use App\Entity\MeasurementLogs\ElectricityMeterVoltageAberrationLogItem;
use App\Entity\MeasurementLogs\ElectricityMeterVoltageLogItem;
use App\Entity\MeasurementLogs\GeneralPurposeMeasurementLogItem;
use App\Entity\MeasurementLogs\GeneralPurposeMeterLogItem;
use App\Entity\MeasurementLogs\GeneralPurposeTextLogItem;
use App\Entity\MeasurementLogs\ImpulseCounterLogItem;
use App\Entity\MeasurementLogs\TemperatureLogItem;
use App\Entity\MeasurementLogs\TempHumidityLogItem;
use App\Entity\MeasurementLogs\ThermostatLogItem;
use App\Enums\ChannelFunction;
use App\EventListener\UnavailableInMaintenance;
use App\Exception\ApiException;
use App\Model\ApiVersions;
use App\Model\IODeviceManager;
use App\Model\MeasurementCsvExporter;
use App\Model\MeasurementLogsEntityManagerProvider;
use App\Model\UserConfigTranslator\SubjectConfigTranslator;
use App\Repository\IODeviceChannelRepository;
use App\Supla\SuplaServerAware;
use App\Utils\DatabaseUtils;
use App\Utils\DateUtils;
use App\Utils\StringUtils;
use Assert\Assertion;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use FOS\RestBundle\Controller\Annotations as Rest;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use OpenApi\Spec as OAS;

class ChannelMeasurementLogsController extends RestController {
    use SuplaServerAware;

    private const RECORD_LIMIT_PER_REQUEST = 10000;

    private const LOGS_TYPE_VOLTAGE_ABERRATIONS = 'voltageAberrations';
    private const LOGS_TYPE_VOLTAGE_HISTORY = 'voltageHistory';
    private const LOGS_TYPE_CURRENT_HISTORY = 'currentHistory';
    private const LOGS_TYPE_POWER_ACTIVE_HISTORY = 'powerActiveHistory';

    /** @var IODeviceManager */
    private $deviceManager;
    /** @var EntityManagerInterface */
    private $entityManager;
    /** @var IODeviceChannelRepository */
    private $channelRepository;
    /** @var SubjectConfigTranslator */
    private $channelParamConfigTranslator;

    public function __construct(
        IODeviceManager $deviceManager,
        IODeviceChannelRepository $channelRepository,
        EntityManagerInterface $measurementLogsEntityManager,
        SubjectConfigTranslator $channelParamConfigTranslator,
        private MeasurementLogsEntityManagerProvider $logsEmProvider,
    ) {
        $this->deviceManager = $deviceManager;
        $this->entityManager = $measurementLogsEntityManager;
        $this->channelRepository = $channelRepository;
        $this->channelParamConfigTranslator = $channelParamConfigTranslator;
    }

    private function getMeasureLogsCount(
        IODeviceChannel $channel,
        $afterTimestamp = 0,
        $beforeTimestamp = 0,
        string $logsType = ''
    ) {
        $table = $this->getLogsTableName($channel, $logsType);

        $unixDate = DatabaseUtils::getTimestampFunction($this->entityManager);
        $sql = "SELECT COUNT(*), MIN($unixDate), MAX($unixDate) FROM $table WHERE channel_id = ? ";

        if ($afterTimestamp > 0 || $beforeTimestamp > 0) {
            if ($afterTimestamp > 0) {
                $sql .= "AND date > ? ";
            }
            if ($beforeTimestamp > 0) {
                $sql .= "AND date < ? ";
            }
        }

        $stmt = $this->entityManager->getConnection()->prepare($sql);
        $stmt->bindValue(1, $channel->getId(), 'integer');

        if ($afterTimestamp > 0 || $beforeTimestamp > 0) {
            $n = 2;
            if ($afterTimestamp > 0) {
                $stmt->bindValue($n, DateUtils::timestampToMysqlUtc($afterTimestamp), 'string');
                $n++;
            }
            if ($beforeTimestamp > 0) {
                $stmt->bindValue($n, DateUtils::timestampToMysqlUtc($beforeTimestamp), 'string');
            }
        }

        $result = $stmt->executeQuery();
        return $result->fetchNumeric();
    }

    private function logItems(
        $table,
        $fields,
        IODeviceChannel $channel,
        $offset,
        $limit,
        int $afterTimestamp = 0,
        int $beforeTimestamp = 0,
        $orderDesc = true,
    ): array {
        $offset = intval($offset);
        $limit = intval($limit);
        if ($limit <= 0) {
            $limit = self::RECORD_LIMIT_PER_REQUEST;
        }

        $order = $orderDesc ? ' ORDER BY date DESC ' : ' ORDER BY date ASC ';
        $unixDate = DatabaseUtils::getTimestampFunction($this->entityManager);
        $sql = "SELECT $unixDate AS date_timestamp, $fields ";
        $sql .= "FROM $table WHERE channel_id = ? ";

        if ($afterTimestamp > 0 || $beforeTimestamp > 0) {
            if ($afterTimestamp > 0) {
                $sql .= "AND date > ? ";
            }

            if ($beforeTimestamp > 0) {
                $sql .= "AND date < ? ";
            }
        }

        DatabaseUtils::turnOffQueryBuffering($this->entityManager);

        $sql .= "$order LIMIT ? OFFSET ?";

        $stmt = $this->entityManager->getConnection()->prepare($sql);
        $n = 1;
        $stmt->bindValue($n++, $channel->getId(), 'integer');
        if ($afterTimestamp > 0) {
            $stmt->bindValue($n++, DateUtils::timestampToMysqlUtc($afterTimestamp), 'string');
        }
        if ($beforeTimestamp > 0) {
            $stmt->bindValue($n++, DateUtils::timestampToMysqlUtc($beforeTimestamp), 'string');
        }
        Assertion::between($limit, 0, self::RECORD_LIMIT_PER_REQUEST, 'Invalid limit.');
        $stmt->bindValue($n++, $limit, 'integer');
        $stmt->bindValue($n++, $offset, 'integer');
        $result = $stmt->executeQuery();
        return $result->fetchAllAssociative();
    }

    private function getLogsTableName(IODeviceChannel $channel, string $logsType): string {
        $this->ensureChannelHasMeasurementLogs($channel);
        $functionDescriptor = $logsType . $channel->getFunction()->getId();
        switch ($functionDescriptor) {
            case ChannelFunction::HUMIDITYANDTEMPERATURE:
            case ChannelFunction::HUMIDITY:
                return 'supla_temphumidity_log';
            case ChannelFunction::THERMOMETER:
                return 'supla_temperature_log';
            case ChannelFunction::ELECTRICITYMETER:
                return 'supla_em_log';
            case self::LOGS_TYPE_VOLTAGE_ABERRATIONS . ChannelFunction::ELECTRICITYMETER:
                return 'supla_em_voltage_aberration_log';
            case self::LOGS_TYPE_VOLTAGE_HISTORY . ChannelFunction::ELECTRICITYMETER:
                return 'supla_em_voltage_log';
            case self::LOGS_TYPE_CURRENT_HISTORY . ChannelFunction::ELECTRICITYMETER:
                return 'supla_em_current_log';
            case self::LOGS_TYPE_POWER_ACTIVE_HISTORY . ChannelFunction::ELECTRICITYMETER:
                return 'supla_em_power_active_log';
            case ChannelFunction::IC_ELECTRICITYMETER:
            case ChannelFunction::IC_GASMETER:
            case ChannelFunction::IC_WATERMETER:
            case ChannelFunction::IC_HEATMETER:
                return 'supla_ic_log';
            case ChannelFunction::THERMOSTAT:
            case ChannelFunction::THERMOSTATHEATPOLHOMEPLUS:
                return 'supla_thermostat_log';
            case ChannelFunction::GENERAL_PURPOSE_MEASUREMENT:
                return 'supla_gp_measurement_log';
            case ChannelFunction::GENERAL_PURPOSE_METER:
                return 'supla_gp_meter_log';
            case ChannelFunction::GENERAL_PURPOSE_TEXT:
                return 'supla_gp_text_log';
            default:
                throw new ApiException('Invalid function.');
        }
    }

    private function ensureChannelHasMeasurementLogs(IODeviceChannel $channel, ?array $allowedFuncList = null): void {
        if ($allowedFuncList == null) {
            $allowedFuncList = [
                ChannelFunction::HUMIDITYANDTEMPERATURE,
                ChannelFunction::THERMOMETER,
                ChannelFunction::HUMIDITY,
                ChannelFunction::ELECTRICITYMETER,
                ChannelFunction::IC_ELECTRICITYMETER,
                ChannelFunction::IC_GASMETER,
                ChannelFunction::IC_WATERMETER,
                ChannelFunction::IC_HEATMETER,
                ChannelFunction::THERMOSTAT,
                ChannelFunction::THERMOSTATHEATPOLHOMEPLUS,
                ChannelFunction::GENERAL_PURPOSE_MEASUREMENT,
                ChannelFunction::GENERAL_PURPOSE_METER,
                ChannelFunction::GENERAL_PURPOSE_TEXT,
            ];
        }
        Assertion::inArray(
            $channel->getFunction()->getId(),
            $allowedFuncList,
            'Cannot fetch measurement logs for channel with function ' . $channel->getFunction()->getName()
        );
    }

    private function getMeasurementLogItemsAction(
        IODeviceChannel $channel,
        $offset,
        $limit,
        int $afterTimestamp = 0,
        int $beforeTimestamp = 0,
        $orderDesc = true,
        string $logsType = ''
    ): array {
        $table = $this->getLogsTableName($channel, $logsType);
        $enc = fn($str) => DatabaseUtils::quoteColumnName($this->entityManager, $str);
        switch ($channel->getFunction()->getId()) {
            case ChannelFunction::HUMIDITYANDTEMPERATURE:
            case ChannelFunction::HUMIDITY:
                return $this->logItems(
                    $table,
                    'temperature, humidity',
                    $channel,
                    $offset,
                    $limit,
                    $afterTimestamp,
                    $beforeTimestamp,
                    $orderDesc,
                );
            case ChannelFunction::THERMOMETER:
                return $this->logItems(
                    $table,
                    'temperature',
                    $channel,
                    $offset,
                    $limit,
                    $afterTimestamp,
                    $beforeTimestamp,
                    $orderDesc,
                );
            case ChannelFunction::ELECTRICITYMETER:
                $columns = 'phase1_fae, phase1_rae, phase1_fre, '
                    . 'phase1_rre, phase2_fae, phase2_rae, phase2_fre, phase2_rre, phase3_fae, '
                    . 'phase3_rae, phase3_fre, phase3_rre, fae_balanced, rae_balanced';
                if ($logsType === self::LOGS_TYPE_VOLTAGE_ABERRATIONS) {
                    $columns = 'phase_no "phaseNo", count_total "countTotal", count_above "countAbove", count_below "countBelow", ' .
                        'sec_below "secBelow", sec_above "secAbove", max_sec_above "maxSecAbove", max_sec_below "maxSecBelow",' .
                        'min_voltage "minVoltage", max_voltage "maxVoltage", avg_voltage "avgVoltage", measurement_time_sec "measurementTimeSec"';
                }
                if (
                    in_array($logsType, [
                    self::LOGS_TYPE_VOLTAGE_HISTORY, self::LOGS_TYPE_CURRENT_HISTORY, self::LOGS_TYPE_POWER_ACTIVE_HISTORY,
                    ])
                ) {
                    $columns = 'phase_no "phaseNo", avg avg, min min, max max';
                }
                return $this->logItems(
                    $table,
                    $columns,
                    $channel,
                    $offset,
                    $limit,
                    $afterTimestamp,
                    $beforeTimestamp,
                    $orderDesc,
                );
            case ChannelFunction::IC_ELECTRICITYMETER:
            case ChannelFunction::IC_GASMETER:
            case ChannelFunction::IC_WATERMETER:
            case ChannelFunction::IC_HEATMETER:
                return $this->logItems(
                    $table,
                    'counter, CAST(calculated_value AS DECIMAL) / 1000 calculated_value',
                    $channel,
                    $offset,
                    $limit,
                    $afterTimestamp,
                    $beforeTimestamp,
                    $orderDesc,
                );
            case ChannelFunction::THERMOSTAT:
            case ChannelFunction::THERMOSTATHEATPOLHOMEPLUS:
                return $this->logItems(
                    $table,
                    "{$enc('on')},measured_temperature,preset_temperature",
                    $channel,
                    $offset,
                    $limit,
                    $afterTimestamp,
                    $beforeTimestamp,
                    $orderDesc,
                );
            case ChannelFunction::GENERAL_PURPOSE_MEASUREMENT:
                return $this->logItems(
                    $table,
                    'open_value, close_value, avg_value, max_value, min_value',
                    $channel,
                    $offset,
                    $limit,
                    $afterTimestamp,
                    $beforeTimestamp,
                    $orderDesc,
                );
            case ChannelFunction::GENERAL_PURPOSE_METER:
                return $this->logItems(
                    $table,
                    'value',
                    $channel,
                    $offset,
                    $limit,
                    $afterTimestamp,
                    $beforeTimestamp,
                    $orderDesc,
                );
            case ChannelFunction::GENERAL_PURPOSE_TEXT:
                return $this->logItems(
                    $table,
                    'value',
                    $channel,
                    $offset,
                    $limit,
                    $afterTimestamp,
                    $beforeTimestamp,
                    $orderDesc,
                );
            default:
                throw new ApiException('Invalid function.');
        }
    }

    /**
     * @deprecated
     * @Rest\Get("/channels/{channel}/temperature-log-count")
     * @Security("channel.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', channel)")
     */
    public function getObsoleteMeasurementTempLogsCountAction(IODeviceChannel $channel, Request $request) {
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        }
        Assertion::eq($channel->getFunction()->getId(), ChannelFunction::THERMOMETER);
        [$count,] = $this->getMeasureLogsCount($channel);
        return $this->view([
            'count' => $count,
            'record_limit_per_request' => self::RECORD_LIMIT_PER_REQUEST,
        ]);
    }

    /**
     * @deprecated
     * @Rest\Get("/channels/{channel}/temperature-and-humidity-count")
     * @Security("channel.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', channel)")
     */
    public function getObsoleteMeasurementHumLogsCountAction(IODeviceChannel $channel, Request $request) {
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        }
        Assertion::eq($channel->getFunction()->getId(), ChannelFunction::HUMIDITYANDTEMPERATURE);
        [$count,] = $this->getMeasureLogsCount($channel);
        return $this->view([
            'count' => $count,
            'record_limit_per_request' => self::RECORD_LIMIT_PER_REQUEST,
        ]);
    }

    /**
     * @deprecated
     * @Rest\Get("/channels/{channel}/temperature-log-items")
     * @Security("channel.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', channel)")
     */
    public function getTempLogItemsAction(Request $request, IODeviceChannel $channel) {
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        }
        $this->ensureChannelHasMeasurementLogs($channel, [ChannelFunction::THERMOMETER]);
        $result = $this->getMeasurementLogItemsAction(
            $channel,
            @$request->query->get('offset'),
            @$request->query->get('limit'),
            0,
            0,
            false
        );
        return $this->handleView($this->view(['log' => $result], Response::HTTP_OK));
    }

    /**
     * @deprecated
     * @Rest\Get("/channels/{channel}/temperature-and-humidity-items")
     * @Security("channel.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', channel)")
     */
    public function getTempHumLogItemsAction(Request $request, IODeviceChannel $channel) {
        if (ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        }
        $this->ensureChannelHasMeasurementLogs($channel, [ChannelFunction::HUMIDITYANDTEMPERATURE]);
        $result = $this->getMeasurementLogItemsAction(
            $channel,
            @$request->query->get('offset'),
            @$request->query->get('limit'),
            0,
            0,
            false
        );
        return $this->handleView($this->view(['log' => $result], Response::HTTP_OK));
    }

    /**
     * @Rest\Get("/channels/{channel}/measurement-logs")
     * @Security("channel.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', channel)")
     */
    #[OAS\Operation\Get(path: '/channels/{channel}/measurement-logs', operationId: 'getChannelMeasurementLogs', summary: 'Get channel measurement logs.', tags: ['Channels'])]
    #[OAS\Parameter(name: 'channel', description: 'ID', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(name: 'afterTimestamp', description: 'Fetch log items created after this timestamp.', in: 'query', schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(name: 'beforeTimestamp', description: 'Fetch log items created before this timestamp.', in: 'query', schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(name: 'order', description: 'Whether to order items ascending or descending by creation date.', in: 'query', schema: new OAS\Schema(type: 'string', default: 'DESC', enum: ['ASC', 'DESC']))]
    #[OAS\Parameter(
        name: 'logsType',
        description: 'Type of the logs to return. Some devices may gather multiple log types.',
        in: 'query',
        schema: new OAS\Schema(type: 'string', enum: ['default', 'voltageHistory', 'powerActiveHistory', 'currentHistory', 'voltageAberrations'])
    )]
    #[OAS\Parameter(name: 'limit', description: 'Maximum items count in response, from 1 to 5000.', in: 'query', schema: new OAS\Schema(type: 'integer', default: 5000, minimum: 1, maximum: 5000))]
    #[OAS\Parameter(name: 'offset', description: 'Pagination offset.', in: 'query', schema: new OAS\Schema(type: 'integer', default: 0))]
    #[OAS\Response(
        response: '200',
        description: 'Success',
        headers: [
                    new OAS\Header(header: 'X-Total-Count', description: 'Total count of logs for this channel.', schema: new OAS\Schema(type: 'integer')),
                    new OAS\Header(header: 'X-Count', description: 'Total count of logs for this channel, considering the supplied filters.', schema: new OAS\Schema(type: 'integer')),
                    new OAS\Header(header: 'X-Min-Timestamp', description: 'Minimum timestamp of the log items, considering the supplied filters.', schema: new OAS\Schema(type: 'integer')),
                    new OAS\Header(header: 'X-Max-Timestamp', description: 'Maximum timestamp of the log items, considering the supplied filters.', schema: new OAS\Schema(type: 'integer'))
                ],
        content: new OAS\MediaType\Json(
            schema: new OAS\Schema(
                oneOf: [
                            new OAS\Schema(
                                type: 'array',
                                description: 'Log item for `THERMOMETER`.',
                                items: new OAS\Schema\Items(properties: ['date_timestamp' => OAS\Type::Integer, 'temperature' => new OAS\Schema(type: 'number', format: 'float')])
                            ),
                            new OAS\Schema(
                                type: 'array',
                                description: 'Log item for `HUMIDITYANDTEMPERATURE`.',
                                items: new OAS\Schema\Items(properties: ['date_timestamp' => OAS\Type::Integer, 'humidity' => new OAS\Schema(type: 'number', format: 'float'), 'temperature' => new OAS\Schema(type: 'number', format: 'float')])
                            ),
                            new OAS\Schema(type: 'array', description: 'Log item for `HUMIDITY`.', items: new OAS\Schema\Items(properties: ['date_timestamp' => OAS\Type::Integer, 'humidity' => new OAS\Schema(type: 'number', format: 'float')])),
                            new OAS\Schema(
                                type: 'array',
                                description: 'Log item for `ELECTRICITYMETER`.',
                                items: new OAS\Schema\Items(
                                    properties: [
                                        'date_timestamp' => OAS\Type::Integer,
                                        'phase1_fae' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase1_rae' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase1_fre' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase1_rre' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase2_fae' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase2_rae' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase2_fre' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase2_rre' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase3_fae' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase3_rae' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase3_fre' => new OAS\Schema(type: 'integer', nullable: true),
                                        'phase3_rre' => new OAS\Schema(type: 'integer', nullable: true),
                                        'fae_balanced' => new OAS\Schema(type: 'integer', nullable: true),
                                        'rae_balanced' => new OAS\Schema(type: 'integer', nullable: true)
                                    ]
                                )
                            ),
                            new OAS\Schema(
                                type: 'array',
                                description: 'Log item for `ELECTRICITYMETER` voltage log.',
                                items: new OAS\Schema\Items(
                                    properties: [
                                        'date_timestamp' => OAS\Type::Integer,
                                        'phaseNo' => OAS\Type::Integer,
                                        'countTotal' => OAS\Type::Integer,
                                        'countAbove' => OAS\Type::Integer,
                                        'countBelow' => OAS\Type::Integer,
                                        'secAbove' => OAS\Type::Integer,
                                        'secBelow' => OAS\Type::Integer,
                                        'maxSecAbove' => OAS\Type::Integer,
                                        'maxSecBelow' => OAS\Type::Integer,
                                        'measurementTimeSec' => OAS\Type::Integer,
                                        'avgVoltage' => OAS\Type::Number,
                                        'minVoltage' => OAS\Type::Number,
                                        'maxVoltage' => OAS\Type::Number
                                    ]
                                )
                            ),
                            new OAS\Schema(
                                type: 'array',
                                description: 'Log item for impulse counters (`IC_*`).',
                                items: new OAS\Schema\Items(properties: ['date_timestamp' => OAS\Type::Integer, 'counter' => OAS\Type::Integer, 'calculated_value' => new OAS\Schema(type: 'number', format: 'float')])
                            ),
                            new OAS\Schema(
                                type: 'array',
                                description: 'Log item for thermostats (`THERMOSTAT*`).',
                                items: new OAS\Schema\Items(
                                    properties: [
                                        'date_timestamp' => OAS\Type::Integer,
                                        'on' => OAS\Type::Boolean,
                                        'measured_temperature' => new OAS\Schema(type: 'number', format: 'float'),
                                        'preset_temperature' => new OAS\Schema(type: 'number', format: 'float')
                                    ]
                                )
                            )
                        ]
            )
        )
    )]
    #[OAS\Response(response: '400', description: 'Unsupported function', content: new OAS\MediaType\Json(ref: '#/components/schemas/ErrorResponse'))]
    public function getMeasurementLogsAction(Request $request, IODeviceChannel $channel) {
        if (!ApiVersions::V2_2()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        }
        $minTimestampParam = intval($request->query->get('afterTimestamp'));
        $maxTimestampParam = intval($request->query->get('beforeTimestamp'));
        $channel = $this->findTargetChannel($channel);
        if (!ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            $this->entityManager->getConnection()->getNativeConnection()->setAttribute(\PDO::ATTR_STRINGIFY_FETCHES, true);
        }
        $logs = $this->getMeasurementLogItemsAction(
            $channel,
            $request->query->get('offset'),
            $request->query->get('limit'),
            $minTimestampParam,
            $maxTimestampParam,
            $request->query->get('order') !== 'ASC',
            $this->getLogsType($request),
        );
        if (ApiVersions::V2_4()->isRequestedEqualOrGreaterThan($request)) {
            $logs = $this->adjustLogsFormat($logs, $channel);
        }
        $view = $this->view($logs, Response::HTTP_OK);
        [$totalCountWithCondition, $minTimestamp, $maxTimestamp] = $this->getMeasureLogsCount(
            $channel,
            $minTimestampParam,
            $maxTimestampParam,
            $this->getLogsType($request)
        );
        if ($minTimestampParam || $maxTimestampParam) {
            [$totalCount,] = $this->getMeasureLogsCount($channel, 0, 0, $this->getLogsType($request));
        } else {
            $totalCount = $totalCountWithCondition;
        }
        $view->setHeader('X-Total-Count', $totalCount);
        $view->setHeader('X-Count', $totalCountWithCondition);
        if ($minTimestamp && $maxTimestamp) {
            $view->setHeader('X-Min-Timestamp', $minTimestamp);
            $view->setHeader('X-Max-Timestamp', $maxTimestamp);
        }
        return $view;
    }

    private function adjustLogsFormat(array $logs, IODeviceChannel $channel): array {
        switch ($channel->getFunction()->getId()) {
            case ChannelFunction::HUMIDITYANDTEMPERATURE:
                return array_map(function (array $item) {
                    return [
                        'date_timestamp' => intval($item['date_timestamp']),
                        'temperature' => floatval($item['temperature']),
                        'humidity' => floatval($item['humidity']),
                    ];
                }, $logs);
            case ChannelFunction::HUMIDITY:
                return array_map(function (array $item) {
                    return [
                        'date_timestamp' => intval($item['date_timestamp']),
                        'humidity' => floatval($item['humidity']),
                    ];
                }, $logs);
            case ChannelFunction::THERMOMETER:
                return array_map(function (array $item) {
                    return [
                        'date_timestamp' => intval($item['date_timestamp']),
                        'temperature' => floatval($item['temperature']),
                    ];
                }, $logs);
            case ChannelFunction::ELECTRICITYMETER:
                return array_map(function (array $item) {
                    array_walk($item, function (&$value, string $field) {
                        if (in_array($field, ['minVoltage', 'maxVoltage', 'avgVoltage', 'min', 'max', 'avg'])) {
                            $value = floatval($value);
                        } else {
                            $value = is_numeric($value) ? intval($value) : $value;
                        }
                    });
                    return $item;
                }, $logs);
            case ChannelFunction::IC_ELECTRICITYMETER:
            case ChannelFunction::IC_GASMETER:
            case ChannelFunction::IC_WATERMETER:
            case ChannelFunction::IC_HEATMETER:
                return array_map(function (array $item) {
                    return [
                        'date_timestamp' => intval($item['date_timestamp']),
                        'counter' => floatval($item['counter']),
                        'calculated_value' => floatval($item['calculated_value']),
                    ];
                }, $logs);
            case ChannelFunction::GENERAL_PURPOSE_METER:
                return array_map(function (array $item) {
                    return [
                        'date_timestamp' => intval($item['date_timestamp']),
                        'value' => floatval($item['value']),
                    ];
                }, $logs);
            case ChannelFunction::GENERAL_PURPOSE_TEXT:
                return array_map(function (array $item) {
                    return [
                        'date_timestamp' => intval($item['date_timestamp']),
                        'value' => $item['value'],
                    ];
                }, $logs);
            case ChannelFunction::THERMOSTAT:
            case ChannelFunction::THERMOSTATHEATPOLHOMEPLUS:
                return array_map(function (array $item) {
                    return [
                        'date_timestamp' => intval($item['date_timestamp']),
                        'on' => boolval($item['on']),
                        'measured_temperature' => floatval($item['measured_temperature']),
                        'preset_temperature' => floatval($item['preset_temperature']),
                    ];
                }, $logs);
            case ChannelFunction::GENERAL_PURPOSE_MEASUREMENT:
                return array_map(function (array $item) {
                    return [
                        'date_timestamp' => intval($item['date_timestamp']),
                        'open_value' => floatval($item['open_value']),
                        'close_value' => floatval($item['close_value']),
                        'avg_value' => floatval($item['avg_value']),
                        'min_value' => floatval($item['min_value']),
                        'max_value' => floatval($item['max_value']),
                    ];
                }, $logs);
            default:
                return $logs;
        }
    }

    private function findTargetChannel(IODeviceChannel $channel): IODeviceChannel {
        $targetChannel = $channel;
        if (
            in_array($channel->getFunction()->getId(), [
            ChannelFunction::POWERSWITCH,
            ChannelFunction::LIGHTSWITCH,
            ChannelFunction::STAIRCASETIMER,
            ])
        ) {
            $channelConfig = $this->channelParamConfigTranslator->getConfig($channel);
            $relatedMeasurementChannelId = $channelConfig['relatedMeterChannelId'] ?? null;
            if ($relatedMeasurementChannelId) {
                $targetChannel = $this->channelRepository->findForUser($channel->getUser(), $relatedMeasurementChannelId);
            }
        }
        return $targetChannel ?: $channel;
    }

    private function deleteMeasurementLogs($entityClass, IODeviceChannel $channel, ?callable $filters = null) {
        $repo = $this->logsEmProvider->getRepository($entityClass);
        $qb = $repo->createQueryBuilder('log')
            ->delete()
            ->where('log.channel_id = :channelId')
            ->setParameters([
                'channelId' => $channel->getId(),
            ]);
        if ($filters) {
            $qb = $filters($qb);
        }
        $qb->getQuery()
            ->execute();
    }

    /**
     * @Rest\Delete("/channels/{channel}/measurement-logs")
     * @Security("channel.belongsToUser(user) and is_granted('ROLE_CHANNELS_RW') and is_granted('accessIdContains', channel)")
     */
    #[UnavailableInMaintenance]
    #[OAS\Operation\Delete(path: '/channels/{channel}/measurement-logs', operationId: 'deleteChannelMeasurementLogs', summary: 'Delete channel measurement logs.', tags: ['Channels'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'channel', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        name: 'logsType',
        description: 'Type of the logs to delete. Some devices may gather multiple log types.',
        in: 'query',
        schema: new OAS\Schema(type: 'string', enum: ['default', 'voltageHistory', 'powerActiveHistory', 'currentHistory', 'voltageAberrations'])
    )]
    #[OAS\Response(response: '204', description: 'Success')]
    #[OAS\Response(response: '400', description: 'Unsupported function', content: new OAS\MediaType\Json(ref: '#/components/schemas/ErrorResponse'))]
    public function deleteMeasurementLogsAction(Request $request, IODeviceChannel $channel) {
        if (!ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        }
        $this->ensureChannelHasMeasurementLogs($channel);
        $logsType = $this->getLogsType($request);
        if ($logsType === self::LOGS_TYPE_VOLTAGE_ABERRATIONS) {
            $this->deleteMeasurementLogs(ElectricityMeterVoltageAberrationLogItem::class, $channel, function (QueryBuilder $qb) use (
                $request
            ) {
                if (in_array($phaseNo = $request->get('phase'), [1, 2, 3])) {
                    $qb->andWhere('log.phaseNo = :phaseNo')->setParameter('phaseNo', $phaseNo);
                }
                return $qb;
            });
        } else {
            $this->deleteMeasurementLogs(ThermostatLogItem::class, $channel);
            $this->deleteMeasurementLogs(ElectricityMeterLogItem::class, $channel);
            $this->deleteMeasurementLogs(ImpulseCounterLogItem::class, $channel);
            $this->deleteMeasurementLogs(TemperatureLogItem::class, $channel);
            $this->deleteMeasurementLogs(TempHumidityLogItem::class, $channel);
            $this->deleteMeasurementLogs(GeneralPurposeMeasurementLogItem::class, $channel);
            $this->deleteMeasurementLogs(GeneralPurposeMeterLogItem::class, $channel);
            $this->deleteMeasurementLogs(GeneralPurposeTextLogItem::class, $channel);
            $this->deleteMeasurementLogs(ElectricityMeterVoltageLogItem::class, $channel);
            $this->deleteMeasurementLogs(ElectricityMeterCurrentLogItem::class, $channel);
            $this->deleteMeasurementLogs(ElectricityMeterPowerActiveLogItem::class, $channel);
        }
        return new Response('', Response::HTTP_NO_CONTENT);
    }

    private function getLogsType(Request $request): string {
        $logsType = $request->query->get('logsType', 'default');
        if ($logsType === 'default') {
            return '';
        } elseif ($logsType === 'voltage') {
            return self::LOGS_TYPE_VOLTAGE_ABERRATIONS;
        } else {
            Assertion::inArray($logsType, [
                self::LOGS_TYPE_VOLTAGE_ABERRATIONS,
                self::LOGS_TYPE_VOLTAGE_HISTORY,
                self::LOGS_TYPE_CURRENT_HISTORY,
                self::LOGS_TYPE_POWER_ACTIVE_HISTORY,
            ]);
            return $logsType;
        }
    }

    /**
     * @Rest\Get("/channels/{channel}/measurement-logs-csv")
     * @Security("channel.belongsToUser(user) and is_granted('ROLE_CHANNELS_FILES') and is_granted('accessIdContains', channel)")
     */
    #[OAS\Operation\Get(path: '/channels/{channel}/measurement-logs-csv', operationId: 'downloadChannelMeasurementLogs', summary: 'Get measurement logs as a zipped CSV file.', tags: ['Channels'])]
    #[OAS\Parameter(description: 'ID', in: 'path', name: 'channel', required: true, schema: new OAS\Schema(type: 'integer'))]
    #[OAS\Parameter(
        name: 'logsType',
        description: 'Type of the logs to delete. Some devices may gather multiple log types.',
        in: 'query',
        schema: new OAS\Schema(type: 'string', enum: ['default', 'voltageAberrations', 'voltageHistory', 'powerActiveHistory', 'currentHistory'])
    )]
    #[OAS\Response(response: '200', description: 'Success', content: new OAS\MediaType(mediaType: 'application/zip'))]
    #[OAS\Response(response: '400', description: 'Unsupported function', content: new OAS\MediaType\Json(ref: '#/components/schemas/ErrorResponse'))]
    public function channelItemGetCSVAction(Request $request, IODeviceChannel $channel, MeasurementCsvExporter $measurementCsvExporter) {
        $logsType = $this->getLogsType($request);
        $filePath = $measurementCsvExporter->createZipArchiveWithLogs($channel, $logsType);
        $prefix = StringUtils::camelCaseToSnakeCaseLower($logsType ?: 'measurement') . '_';
        return new StreamedResponse(
            function () use ($filePath) {
                readfile($filePath);
                unlink($filePath);
            },
            200,
            [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => 'attachment; filename="' . $prefix . $channel->getId() . '.zip"',
            ]
        );
    }
}
