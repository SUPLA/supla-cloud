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
use App\Entity\MeasurementLogs\EnergyPriceLogItem;
use App\Model\ApiVersions;
use App\Model\TimeProvider;
use App\Model\Transactional;
use App\Model\UserConfigTranslator\SubjectConfigTranslator;
use App\Repository\AmazonAlexaRepository;
use App\Repository\GoogleHomeRepository;
use App\Serialization\RequestFiller\AmazonAlexaRequestFiller;
use App\Serialization\RequestFiller\GoogleHomeRequestFiller;
use App\Supla\SuplaAutodiscover;
use App\Supla\SuplaOcrClient;
use App\Supla\SuplaServerAware;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class IntegrationsController extends RestController {
    use SuplaServerAware;
    use Transactional;

    #[IsGranted('ROLE_CHANNELS_EA')]
    #[Route('/integrations/amazon-alexa', methods: ['PUT'])]
    public function putAmazonAlexaAction(
        Request $request,
        AmazonAlexaRequestFiller $filler,
        AmazonAlexaRepository $amazonAlexaRepository
    ) {
        $source = $filler->fillFromRequest($request);
        if (!ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        };

        try {
            $aegc = $amazonAlexaRepository->findForUser($this->getUser());
            $aegc->setAccessToken($source->getAccessToken());
            $aegc->setExpiresAt($source->getExpiresAt());
            $aegc->setRefreshToken($source->getRefreshToken());
            $aegc->setRegion($source->getRegion());
        } catch (NotFoundHttpException $e) {
            $aegc = $source;
            $aegc->setRegDate(new \DateTime());
        };

        $this->transactional(function (EntityManagerInterface $em) use ($aegc) {
            $em->persist($aegc);
        });

        $this->suplaServer->amazonAlexaCredentialsChanged();

        return $this->handleView($this->view(null, Response::HTTP_OK));
    }

    #[IsGranted('ROLE_CHANNELS_EA')]
    #[Route('/integrations/google-home', methods: ['PUT'])]
    public function putGoogleHomeAction(
        Request $request,
        GoogleHomeRequestFiller $filler,
        GoogleHomeRepository $googleHomeRepository
    ) {
        $source = $filler->fillFromRequest($request);
        if (!ApiVersions::V2_3()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        };

        try {
            $gh = $googleHomeRepository->findForUser($this->getUser());
            $gh->setAccessToken($source->getAccessToken());
        } catch (NotFoundHttpException $e) {
            $gh = $source;
            $gh->setRegDate(new \DateTime());
        };

        $this->transactional(function (EntityManagerInterface $em) use ($gh) {
            $em->persist($gh);
        });

        $this->suplaServer->googleHomeCredentialsChanged();

        return $this->handleView($this->view(null, Response::HTTP_OK));
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', subject)"),
        subject: 'channel'
    )]
    #[Route('/integrations/ocr/{channel}/images/latest', methods: ['GET'])]
    public function getLatestOcrImageAction(
        Request $request,
        IODeviceChannel $channel,
        SuplaOcrClient $ocr,
        SubjectConfigTranslator $configTranslator
    ) {
        if (!ApiVersions::V3()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        };
        $config = $configTranslator->getConfig($channel);
        if (!isset($config['ocr'])) {
            throw new NotFoundHttpException();
        }
        $synced = $channel->getProperty('ocr', [])['ocrSynced'] ?? false;
        if (!$synced) {
            $ocr->registerDevice($channel);
        }
        $image = $ocr->getLatestImage($channel);
        return $this->view($image);
    }

    #[IsGranted(
        new Expression("subject.belongsToUser(user) and is_granted('ROLE_CHANNELS_R') and is_granted('accessIdContains', subject)"),
        subject: 'channel'
    )]
    #[Route('/integrations/ocr/{channel}/images', methods: ['GET'])]
    public function getLatestOcrImagesAction(
        Request $request,
        IODeviceChannel $channel,
        SuplaOcrClient $ocr,
        SubjectConfigTranslator $configTranslator
    ) {
        if (!ApiVersions::V3()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        };
        $config = $configTranslator->getConfig($channel);
        if (!isset($config['ocr'])) {
            throw new NotFoundHttpException();
        }
        $synced = $channel->getProperty('ocr', [])['ocrSynced'] ?? false;
        if (!$synced) {
            $ocr->registerDevice($channel);
        }
        $images = $ocr->getLatestImages($channel);
        return $this->view($images);
    }

    #[IsGranted('ROLE_CHANNELS_R')]
    #[Route('/integrations/openweather/cities', methods: ['GET'])]
    public function getAvailableOpenWeatherCitiesAction(Request $request, SuplaAutodiscover $ad) {
        if (!ApiVersions::V3()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        };
        $cities = $ad->getOpenWeatherCities();
        return $this->view($cities);
    }

    #[IsGranted('ROLE_CHANNELS_R')]
    #[Route('/integrations/energy-price-forecast/parameters', methods: ['GET'])]
    public function getAvailableEnergyPriceParameters(
        Request $request,
        EntityManagerInterface $measurementLogsEntityManager,
        TimeProvider $timeProvider,
    ) {
        if (!ApiVersions::V3()->isRequestedEqualOrGreaterThan($request)) {
            throw new NotFoundHttpException();
        };
        $parameters = ['rce', 'pdgsz'];
        $logsWithFixing = $measurementLogsEntityManager->getRepository(EnergyPriceLogItem::class)
            ->createQueryBuilder('e')
            ->where('e.dateFrom >= :date')
            ->andWhere('e.fixing1 IS NOT NULL OR e.fixing1Hourly IS NOT NULL')
            ->setParameter('date', $timeProvider->getDateTime(\DateInterval::createFromDateString("-2 days")))
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();
        if ($logsWithFixing) {
            $parameters[] = 'fixing1';
            $parameters[] = 'fixing2';
            $parameters[] = 'fixing1_hourly';
            $parameters[] = 'fixing2_hourly';
        }
        return $this->view($parameters);
    }
}
