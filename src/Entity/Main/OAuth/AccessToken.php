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
use App\Entity\BelongsToUser;
use App\Entity\Main\AccessID;
use App\Enums\ApiClientType;
use Doctrine\ORM\Mapping as ORM;
use FOS\OAuthServerBundle\Entity\AccessToken as BaseAccessToken;
use FOS\OAuthServerBundle\Model\ClientInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * @ORM\Entity(repositoryClass="App\Repository\AccessTokenRepository")
 * @ORM\Table(name="supla_oauth_access_tokens")
 * @ORM\AttributeOverrides({@ORM\AttributeOverride(name="scope", column=@ORM\Column(length=2000))})
 */
class AccessToken extends BaseAccessToken {
    use BelongsToUser;

    /**
     * @ORM\Id
     * @ORM\Column(type="integer")
     * @ORM\GeneratedValue(strategy="AUTO")
     * @Groups({"basic"})
     */
    protected $id;

    /**
     * @ORM\ManyToOne(targetEntity="ApiClient")
     * @ORM\JoinColumn(nullable=true, onDelete="CASCADE")
     */
    protected ?ClientInterface $client;

    /**
     * @ORM\ManyToOne(targetEntity="App\Entity\Main\User")
     * @ORM\JoinColumn(nullable=true, onDelete="CASCADE")
     */
    protected ?UserInterface $user;

    /**
     * @ORM\ManyToOne(targetEntity="RefreshToken")
     * @ORM\JoinColumn(name="issued_with_refresh_token_id", nullable=true, onDelete="SET NULL")
     */
    protected $issuedWithRefreshToken;

    /**
     * @ORM\Column(name="name", type="string", length=100, nullable=true)
     * @Groups({"basic"})
     */
    private $name;

    /**
     * @ORM\ManyToOne(targetEntity="App\Entity\Main\AccessID")
     * @ORM\JoinColumn(name="access_id", referencedColumnName="id", nullable=true, onDelete="CASCADE")
     */
    private $accessId;

    /**
     * @ORM\ManyToOne(targetEntity="App\Entity\Main\OAuth\ApiClientAuthorization")
     * @ORM\JoinColumn(name="api_client_authorization_id", referencedColumnName="id", nullable=true, onDelete="CASCADE")
     */
    private $apiClientAuthorization;

    /**
     * @ORM\Column(name="issuer_ip", type="ipaddress", nullable=true, options={"unsigned"=true})
     */
    private $issuerIp;

    /**
     * @ORM\Column(name="issuer_browser_string", type="string", length=255, nullable=true)
     */
    private $issuerBrowserString;

    /**
     * @ORM\Column(name="issued_for", type="string", length=255, nullable=true)
     * @Groups({"basic"})
     */
    private $issuedFor;

    public function __construct(?Request $request = null) {
        $this->expiresAt = 0;
        $this->client = null;
        if ($request) {
            $this->issuerIp = $request->getClientIp();
            $this->issuerBrowserString = $request->headers->get('User-Agent');
        }
    }

    /**
     * Klapaudius/oauth-server-bundle declares Token::$expiresAt as a typed
     * `int` while keeping the column nullable in the Doctrine mapping. NULL
     * cannot be hydrated into a non-nullable typed property, so the property
     * stays uninitialized for legacy non-expiring tokens (`expires_at IS NULL`).
     * Reading it from the parent's hasExpired() then throws "must not be
     * accessed before initialization".
     *
     * isset() returns false on an uninitialized typed property without
     * triggering the error. Treating 0 / unset as "never expires" matches the
     * legacy semantics of NULL expires_at = personal / non-expiring token.
     */
    public function hasExpired(): bool {
        if (!isset($this->expiresAt) || $this->expiresAt <= 0) {
            return false;
        }
        return time() > $this->expiresAt;
    }

    /**
     * Defensive against an uninitialized typed `int $expiresAt` after Doctrine
     * hydration of a row with NULL expires_at — same reason as in hasExpired().
     */
    public function getExpiresAt(): int {
        return $this->expiresAt ?? 0;
    }

    /** @Groups({"basic"}) */
    public function getScope(): string {
        return parent::getScope();
    }

    /** @Groups({"token"}) */
    public function getToken(): string {
        return parent::getToken();
    }

    public function getName() {
        return $this->name;
    }

    public function setName(string $name) {
        $this->name = $name;
    }

    public function setScope($scope) {
        parent::setScope((string)(new OAuthScope($scope))->ensureThatAllScopesAreKnown()->addImplicitScopes());
    }

    public function isPersonal(): bool {
        return !$this->getExpiresAt();
    }

    public function isForWebapp(): bool {
        return $this->client && $this->client->getType()->getValue() === ApiClientType::WEBAPP
            && (new OAuthScope($this->scope))->hasScope('channels_ea');
    }

    public function isForPublicApp(): bool {
        return $this->client && $this->client->getType()->getValue() === ApiClientType::BROKER;
    }

    /** @return AccessID|null */
    public function getAccessId() {
        return $this->accessId;
    }

    public function getApiClientAuthorization(): ?ApiClientAuthorization {
        return $this->apiClientAuthorization;
    }

    public function setApiClientAuthorization(ApiClientAuthorization $apiClientAuthorization) {
        $this->apiClientAuthorization = $apiClientAuthorization;
    }

    public function getIssuedWithRefreshToken(): ?RefreshToken {
        return $this->issuedWithRefreshToken;
    }

    public function setIssuedWithRefreshToken(?RefreshToken $refreshToken): void {
        $this->issuedWithRefreshToken = $refreshToken;
    }

    public function getIssuerIp(): ?string {
        return $this->issuerIp;
    }

    public function getIssuerBrowserString(): ?string {
        return $this->issuerBrowserString;
    }

    public function getIssuedFor(): ?string {
        return $this->issuedFor;
    }

    public function setIssuedFor(string $issuedFor): void {
        $this->issuedFor = $issuedFor;
    }
}
