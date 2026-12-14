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

namespace App\Tests\Integration\Controller;

use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\Traits\ResponseAssertions;
use App\Tests\Integration\Traits\SuplaApiHelper;
use Symfony\Component\Yaml\Yaml;

/** @small */
class DefaultControllerIntegrationTest extends IntegrationTestCase {
    use SuplaApiHelper;
    use ResponseAssertions;

    public function testGettingOAuthAuthorizationServerMetadata(): void {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $issuer = rtrim(self::getContainer()->getParameter('supla.broker_public_url'), '/');
        $client->request('GET', '/.well-known/oauth-authorization-server');

        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $this->assertSame('application/json', $response->headers->get('Content-Type'));
        $this->assertSame([
            'issuer' => $issuer,
            'authorization_endpoint' => $issuer . '/oauth/v2/auth',
            'token_endpoint' => $issuer . '/oauth/v2/token',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post'],
        ], json_decode($response->getContent(), true));
    }

    public function testGettingApiDocs() {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->request('GET', '/api-docs/supla-api-docs.yaml');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = $response->getContent();
        $this->assertStringContainsString('SUPLA Cloud API', $content);
        $this->assertStringContainsString('supla.local', $content);
        $this->assertStringContainsString('components/schemas/AccessIdentifier', $content);
    }

    public function testSensioTemplatesAndHomepageCacheHeaders(): void {
        self::ensureKernelShutdown();
        $client = self::createClient();
        foreach (
            [
            '/api-docs/docs.html?v=2.3.0' => '/api-docs/supla-api-docs.yaml',
            '/api-docs/docs.html' => '/api-docs/supla-api-docs-v3.yaml',
            '/api-docs/oauth2-redirect.html' => 'swaggerUIRedirectOauth2',
            '/' => '<html',
            ] as $path => $expected
        ) {
            $client->request('GET', $path);
            $response = $client->getResponse();
            $this->assertStatusCode(200, $response);
            $this->assertStringContainsString($expected, $response->getContent());
            $this->assertStringContainsString('text/html', $response->headers->get('Content-Type'));
        }
        $this->assertSame('Fri, 01 Jan 2016 00:00:00 GMT', $response->headers->get('Expires'));
    }

    public function testGettingApiDocsV24() {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->request('GET', '/api-docs/supla-api-docs-v3.yaml');
        $response = $client->getResponse();
        $this->assertStatusCode(200, $response);
        $content = $response->getContent();
        $this->assertStringContainsString('SUPLA Cloud API', $content);
        $this->assertStringContainsString('supla.local', $content);
        $this->assertStringContainsString('components/schemas/AccessIdentifier', $content);

        $document = Yaml::parse($content);
        $this->assertSame('3.0.0', $document['openapi']);
        $this->assertSame('SUPLA Cloud API', $document['info']['title']);
        $this->assertSame(self::getContainer()->getParameter('supla.version'), $document['info']['version']);
        $this->assertSame('getLocations', $document['paths']['/locations']['get']['operationId']);
        $this->assertSame(
            '#/components/schemas/Location',
            $document['paths']['/locations']['get']['responses'][200]['content']['application/json']['schema']['items']['$ref']
        );
        $this->assertSame([['BearerAuth' => []], ['OAuth2' => []]], $document['security']);
        $this->assertSame('bearer', $document['components']['securitySchemes']['BearerAuth']['scheme']);
        $this->assertArrayHasKey(
            'channels_r',
            $document['components']['securitySchemes']['OAuth2']['flows']['authorizationCode']['scopes']
        );
        $schemas = $document['components']['schemas'];
        $this->assertArrayHasKey('CalcfgActionResult', $schemas);
        $this->assertArrayHasKey('ChannelConfigAlexaSettings', $schemas);
        $this->assertArrayHasKey('ChannelConfigGoogleHomeSettings', $schemas);
        $this->assertArrayHasKey('tilt', $schemas['ChannelActionParamsPercentageAndTilt']['properties']);

        $nodes = new \RecursiveIteratorIterator(new \RecursiveArrayIterator($document));
        foreach ($nodes as $key => $value) {
            if ($key !== '$ref' || !is_string($value) || !str_starts_with($value, '#/')) {
                continue;
            }
            $target = $document;
            foreach (explode('/', substr($value, 2)) as $segment) {
                $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
                $this->assertIsArray($target, "Invalid reference $value");
                $this->assertArrayHasKey($segment, $target, "Invalid reference $value");
                $target = $target[$segment];
            }
        }
    }
}
