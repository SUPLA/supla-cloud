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

namespace App\Entity\Main\OAuth;

use App\Auth\OAuthScope;
use Doctrine\ORM\Mapping as ORM;
use FOS\OAuthServerBundle\Entity\AuthCode as BaseAuthCode;
use FOS\OAuthServerBundle\Model\ClientInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @ORM\Entity
 * @ORM\Table(name="supla_oauth_auth_codes")
 */
class AuthCode extends BaseAuthCode {
    /**
     * @ORM\Id
     * @ORM\Column(type="integer")
     * @ORM\GeneratedValue(strategy="AUTO")
     */
    protected $id;

    /**
     * @ORM\ManyToOne(targetEntity="ApiClient")
     * @ORM\JoinColumn(nullable=false, onDelete="CASCADE")
     */
    protected ?ClientInterface $client;

    /**
     * @ORM\ManyToOne(targetEntity="App\Entity\Main\User")
     * @ORM\JoinColumn(nullable=false, onDelete="CASCADE")
     */
    protected ?UserInterface $user;

    /** Nullable for authorization codes issued before PKCE support or without PKCE. @ORM\Column(type="string", length=128, nullable=true) */
    private ?string $codeChallenge = null;

    /** Nullable for authorization codes issued before PKCE support or without PKCE. @ORM\Column(type="string", length=20, nullable=true) */
    private ?string $codeChallengeMethod = null;

    public function getCodeChallenge(): ?string {
        return $this->codeChallenge;
    }

    public function setCodeChallenge(?string $codeChallenge): void {
        $this->codeChallenge = $codeChallenge;
    }

    public function getCodeChallengeMethod(): ?string {
        return $this->codeChallengeMethod;
    }

    public function setCodeChallengeMethod(?string $codeChallengeMethod): void {
        $this->codeChallengeMethod = $codeChallengeMethod;
    }

    public function setScope($scope) {
        parent::setScope((string)(new OAuthScope($scope))->ensureThatAllScopesAreSupported()->addImplicitScopes());
    }
}
