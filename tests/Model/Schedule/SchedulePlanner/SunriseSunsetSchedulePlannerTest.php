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

namespace App\Tests\Model\Schedule\SchedulePlanner;

// @codingStandardsIgnoreFile

use App\Model\Schedule\SchedulePlanners\CompositeSchedulePlanner;
use App\Model\Schedule\SchedulePlanners\SunriseSunsetSchedulePlanner;
use DateTime;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

date_default_timezone_set('UTC');

class SunriseSunsetSchedulePlannerTest extends TestCase {
    /**
     * @dataProvider calculatingNextRunDateProvider
     */
    public function testCalculatingNextRunDate($startDate, $cronExpression, $expectedNextRunDate, $timezone = 'Europe/Warsaw') {
        $sunPlanner = new SunriseSunsetSchedulePlanner();
        $schedulePlanner = new CompositeSchedulePlanner([$sunPlanner]); // wrap in composite to handle timezone correctly
        $schedule = new ScheduleWithTimezone($cronExpression, $timezone);
        $format = 'Y-m-d H:i';
        $formatter = CompositeSchedulePlannerTest::formatPlannedTimestamp($format);
        $startDate = DateTime::createFromFormat($format, $startDate, new DateTimeZone($timezone));
        $this->assertTrue($sunPlanner->canCalculateFor($cronExpression));
        $nextExecution = $schedulePlanner->calculateNextScheduleExecution($schedule, $startDate);
        $this->assertEquals($expectedNextRunDate, $formatter($nextExecution));
    }

    public static function calculatingNextRunDateProvider() {
        return [
            ['2017-01-01 00:00', 'SR0 * * * *', '2017-01-01 07:45'], // sunrise: 7:46, http://suncalc.net/#/52.2297,21.0122,11/2017.01.01/13:11
            ['2016-12-31 23:00', 'SR0 * * * *', '2017-01-01 07:45'], // sunrise: 7:46, http://suncalc.net/#/52.2297,21.0122,11/2017.01.01/13:11
            ['2017-01-01 00:00', 'SS0 * * * *', '2017-01-01 15:34'], // sunset: 15:34
            ['2017-06-24 00:00', 'SR0 * * * *', '2017-06-24 04:15'], // sunrise: 4:15, http://suncalc.net/#/52.2297,21.0122,11/2017.06.24/13:11
            ['2017-06-24 00:00', 'SS0 * * * *', '2017-06-24 21:02'], // sunrise: 21:02
            ['2017-06-29 00:00', 'SR0 * * * *', '2017-06-29 04:18'], // sunrise: 4:18, http://suncalc.net/#/52.2297,21.0122,11/2017.06.29/13:11
            ['2017-06-29 00:00', 'SS0 * * * *', '2017-06-29 21:01'], // sunset: 21:02
            ['2017-06-28 23:59', 'SS0 * * * *', '2017-06-29 16:56', 'Australia/Sydney'],
            ['2017-06-29 00:00', 'SS0 * * * *', '2017-06-29 16:56', 'Australia/Sydney'],
            ['2017-06-29 00:01', 'SS0 * * * *', '2017-06-29 16:56', 'Australia/Sydney'],
            ['2017-06-24 04:06', 'SR0 * * * *', '2017-06-24 04:15'],
            ['2017-06-24 04:15', 'SR0 * * * *', '2017-06-25 04:15'],
            ['2017-06-24 04:11', 'SR5 * * * *', '2017-06-24 04:20'],
            ['2017-06-24 04:14', 'SR15 * * * *', '2017-06-24 04:30'],
            ['2017-06-24 04:14', 'SR-5 * * * *', '2017-06-25 04:10'],
            ['2017-06-24 04:00', 'SR-5 * * * *', '2017-06-24 04:10'],
            ['2017-06-24 01:00', 'SR-15 * * * *', '2017-06-24 04:00'],
            ['2017-06-24 01:00', 'SR-150 * * * *', '2017-06-24 01:45'],
            ['2017-06-24 01:00', 'SR150 * * * *', '2017-06-24 06:45'],
            ['2017-06-24 04:15', 'SR0 * * * *', '2017-06-25 04:15'],
            ['2017-06-24 06:15', 'SR0 * * * *', '2017-06-25 04:15'],
            ['2017-02-18 13:51', 'SR0 * * * *', '2017-02-19 06:45'],
            ['2017-02-18 13:51', 'SS0 * * * *', '2017-02-18 16:55'],
            ['2017-02-18 13:51', 'SS0 * * * 1,2,3,4,5', '2017-02-20 16:59'], // only chosen weekdays
//           saturday                            friday
            ['2017-02-18 13:51', 'SR0 * * * 5', '2017-02-24 06:32'],
//           saturday                            next saturday
            ['2017-02-18 13:51', 'SR0 * * * 6', '2017-02-25 06:30'],
            ['2017-02-19 13:51', 'SR0 * * * 6', '2017-02-25 06:30'],
            ['2017-02-18 13:51', 'SR0 * 14 3 *', '2017-03-14 05:52'],
            ['2017-02-19 11:36', 'SS0 * * * *', '2017-02-19 17:44', 'Asia/Shanghai'], // it caused stackoverflow in the past
            ['2017-11-19 11:36', 'SS0 * * * *', '2017-11-19 17:50', 'Asia/Colombo'], // GMT+5.5
            ['2017-03-25 18:13', 'SS0 * * * *', '2017-03-25 18:21', 'Asia/Colombo'], // GMT+5.5
            ['2017-03-25 18:20', 'SS0 * * * *', '2017-03-26 18:21', 'Asia/Colombo'], // GMT+5.5
            ['2017-03-25 18:21', 'SS0 * * * *', '2017-03-26 18:21', 'Asia/Colombo'], // GMT+5.5
        ];
    }

    // https://github.com/SUPLA/supla-cloud/issues/78
    public function testNextRunDateIsAlwaysOnTheNextDay() {
        $schedulePlanner = new CompositeSchedulePlanner([new SunriseSunsetSchedulePlanner()]);
        $schedule = new ScheduleWithTimezone('SS0 * * * *', 'Europe/Warsaw');
        $format = 'Y-m-d H:i';
        $formatter = CompositeSchedulePlannerTest::formatPlannedTimestamp($format);
        $startDate = DateTime::createFromFormat($format, '2017-04-23 15:00', new DateTimeZone('Europe/Warsaw'));
        $nextExecution = $schedulePlanner->calculateNextScheduleExecution($schedule, $startDate);
        $this->assertEquals('2017-04-23 19:48', $formatter($nextExecution));
        $nextExecution = $schedulePlanner->calculateNextScheduleExecution($schedule, $nextExecution->getPlannedTimestamp());
        $this->assertEquals('2017-04-24 19:50', $formatter($nextExecution));
    }

    // https://github.com/SUPLA/supla-cloud/issues/405
    public function testDoubleGenerationOfScheduleExection() {
        $schedulePlanner = new CompositeSchedulePlanner([new SunriseSunsetSchedulePlanner()]);
        $schedule = new ScheduleWithTimezone('SR0 * * * *', 'Europe/Warsaw');
        $format = 'Y-m-d H:i';
        $formatter = CompositeSchedulePlannerTest::formatPlannedTimestamp($format);
        $startDate = DateTime::createFromFormat($format, '2020-11-03 01:00', new DateTimeZone('Europe/Warsaw'));
        $nextExecution = $schedulePlanner->calculateNextScheduleExecution($schedule, $startDate);
        $this->assertEquals('2020-11-03 06:36', $formatter($nextExecution));
        $nextExecution = $schedulePlanner->calculateNextScheduleExecution($schedule, $nextExecution->getPlannedTimestamp());
        $this->assertEquals('2020-11-04 06:36', $formatter($nextExecution));
        $nextExecution = $schedulePlanner->calculateNextScheduleExecution($schedule, $nextExecution->getPlannedTimestamp());
        $this->assertEquals('2020-11-05 06:40', $formatter($nextExecution));
    }

    /**
     * @dataProvider invalidOffsetsProvider
     */
    public function testRejectsOffsetsOver24Hours($crontab) {
        $sunPlanner = new SunriseSunsetSchedulePlanner();
        $planner = new CompositeSchedulePlanner([$sunPlanner]);
        $this->expectException(InvalidArgumentException::class);
        $planner->validateCrontab($crontab);
    }

    public static function invalidOffsetsProvider() {
        return [
            ['SR-1441 * * * *'],
            ['SR1441 * * * *'],
            ['SS-1441 * * * *'],
            ['SS1441 * * * *'],
            ['SR-100000000000 * * * *'],
            ['SS999999999999999999999999999999 * * * *'],
        ];
    }

    public function testAcceptsOffsetsAt24HourBoundary() {
        $planner = new CompositeSchedulePlanner([new SunriseSunsetSchedulePlanner()]);
        foreach (['SR-1440', 'SR1440', 'SS-1440', 'SS1440'] as $expression) {
            $planner->validateCrontab("$expression * * * *");
        }
        $this->addToAssertionCount(1);
    }

    public function testPreviewRejectsInvalidOffsetWithoutPriorValidation() {
        $planner = new CompositeSchedulePlanner([new SunriseSunsetSchedulePlanner()]);
        $schedule = new ScheduleWithTimezone('SR-4000000000 * * * *');
        $start = new DateTime('2026-12-16 13:23:03', new DateTimeZone('Europe/Warsaw'));
        $this->expectException(InvalidArgumentException::class);
        $planner->calculateNextScheduleExecution($schedule, $start);
    }

    /**
     * @dataProvider polarDatesProvider
     */
    public function testSkipsDatesWithoutSunriseOrSunset($start, $crontab, $expected) {
        $planner = new CompositeSchedulePlanner([new SunriseSunsetSchedulePlanner()]);
        $schedule = new ScheduleWithTimezone($crontab, 'Arctic/Longyearbyen');
        $startDate = new DateTime($start, $schedule->getUserTimezone());
        $actual = $planner->calculateNextScheduleExecution($schedule, $startDate);
        $this->assertSame($expected, $actual->getPlannedTimestamp()->format('Y-m-d H:i'));
    }

    public static function polarDatesProvider() {
        return [
            ['2026-12-16 13:23', 'SR0 * * * *', '2027-02-15 11:30'],
            ['2026-12-16 13:23', 'SS0 * * * *', '2027-02-15 12:51'],
            ['2026-06-21 12:00', 'SR0 * * * *', '2026-08-24 01:35'],
            ['2026-06-21 12:00', 'SS0 * * * *', '2026-08-25 00:22'],
            ['2026-12-16 13:23', 'SR0 * * * 1', '2027-02-15 11:30'],
            ['2026-12-16 13:23', 'SR0 * * * 2', '2027-02-16 11:01'],
            ['2026-12-16 13:23', 'SR-1440 * * * *', '2027-02-14 11:30'],
            ['2026-12-16 13:23', 'SS1440 * * * *', '2027-02-16 12:51'],
            ['2026-04-18 23:00', 'SR0 * * * *', '2026-08-24 01:35'],
            ['2026-04-19 23:00', 'SS0 * * * *', '2026-08-25 00:22'],
            ['2026-08-24 23:00', 'SR0 * * * *', '2026-08-25 02:05'],
        ];
    }

    public function testPolarScheduleWithoutPossibleEventTerminatesAndRestoresTimezone() {
        $planner = new CompositeSchedulePlanner([new SunriseSunsetSchedulePlanner()]);
        $schedule = new ScheduleWithTimezone('SR0 * 25 12 *', 'Arctic/Longyearbyen');
        $start = new DateTime('2026-12-16 13:23', $schedule->getUserTimezone());
        $timezone = date_default_timezone_get();
        try {
            $planner->calculateNextScheduleExecution($schedule, $start);
            $this->fail('A schedule without a sunrise should not produce an execution.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Could not find a sunrise or sunset', $e->getMessage());
            $this->assertSame($timezone, date_default_timezone_get());
        }
    }
}
