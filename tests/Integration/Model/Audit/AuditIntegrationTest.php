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

namespace App\Tests\Integration\Model\Audit;

use App\Entity\Main\AuditEntry;
use App\Enums\AuditedEvent;
use App\Model\Audit\Audit;
use App\Model\Audit\AuditIpAddress;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\Common\Collections\Criteria;

class AuditIntegrationTest extends IntegrationTestCase {
    /** @var Audit */
    private $audit;

    /** @before */
    public function init() {
        $this->audit = self::getContainer()->get(Audit::class);
    }

    public function testSavingSimpleAuditEntry() {
        $this->audit->newEntry(AuditedEvent::AUTHENTICATION_SUCCESS())->setTextParam('aaa')->buildAndFlush();
        $entries = $this->audit->getRepository()->findAll();
        $this->assertCount(1, $entries);
        /** @var AuditEntry $entry */
        $entry = current($entries);
        $this->assertEquals(AuditedEvent::AUTHENTICATION_SUCCESS(), $entry->getEvent());
        $this->assertEquals('aaa', $entry->getTextParam());
    }

    public function testSavingAndFindingIpv6() {
        $this->audit->newEntry(AuditedEvent::AUTHENTICATION_FAILURE())
            ->setIp('2001:0db8:0:0:0:0:0:1')
            ->buildAndFlush();
        $this->getEntityManager()->clear();
        $criteria = Criteria::create()->where(Criteria::expr()->eq('ip', AuditIpAddress::pack('2001:db8::1')));
        $entries = $this->audit->getRepository()->matching($criteria)->toArray();
        $this->assertCount(1, $entries);
        $this->assertSame('2001:db8::1', current($entries)->getIp());
    }

    public function testSavingAndFindingIpv4() {
        $this->audit->newEntry(AuditedEvent::AUTHENTICATION_FAILURE())
            ->setIp('192.0.2.1')
            ->buildAndFlush();
        $this->assertSame(
            '00000000000000000000FFFFC0000201',
            $this->getEntityManager()->getConnection()->fetchOne('SELECT HEX(ip) FROM supla_audit')
        );
        $this->getEntityManager()->clear();
        $criteria = Criteria::create()->where(Criteria::expr()->eq('ip', AuditIpAddress::pack('::ffff:192.0.2.1')));
        $entries = $this->audit->getRepository()->matching($criteria)->toArray();
        $this->assertCount(1, $entries);
        $this->assertSame('192.0.2.1', current($entries)->getIp());
        $this->assertSame('192.0.2.1', current($entries)->getIpv4());
    }
}
