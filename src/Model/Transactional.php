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

namespace App\Model;

use App\Entity\Main\User;
use App\Supla\SuplaServerAware;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\Attribute\Required;

trait Transactional {
    use SuplaServerAware;

    protected EntityManagerInterface $entityManager;

    #[Required]
    public function setEntityManager(EntityManagerInterface $entityManager) {
        $this->entityManager = $entityManager;
    }

    public function transactional(callable $function) {
        try {
            $result = $this->entityManager->wrapInTransaction($function);
        } catch (\Throwable $e) {
            $this->suplaServer->clearPostponedCommands();
            throw $e;
        }
        $this->suplaServer->flushPostponedCommands();
        return $result;
    }

    public function transactionWithAccountLock(User $user, callable $function) {
        return $this->transactional(function (EntityManagerInterface $em) use ($user, $function) {
            $lockedId = $em->getConnection()->fetchOne('SELECT id FROM supla_user WHERE id = ? FOR UPDATE', [$user->getId()]);
            if ($lockedId === false) {
                throw new \RuntimeException('Cannot lock a missing account.');
            }
            return $function($em);
        });
    }
}
