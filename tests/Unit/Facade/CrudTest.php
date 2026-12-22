<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

use PHPUnit\Framework\Attributes\CoversClass;
use VetmanagerApiGateway\ActiveRecord\Client\AbstractClient;
use VetmanagerApiGateway\Facade\AbstractFacade;
use VetmanagerApiGateway\Facade\CityType;
use VetmanagerApiGateway\Facade\Client;

#[CoversClass(AbstractFacade::class)]
#[CoversClass(CityType::class)]
#[CoversClass(Client::class)]
#[CoversClass(AbstractClient::class)]
final class CrudTest extends RestTestCase
{
    public function testCityTypeFacadeSupportsCrud(): void
    {
        $types = $this->gateway->getCityType();
        $row = ['id' => '12', 'title' => 'Town'];
        $this->respondWith(['cityType' => [$row]], 201);
        $created = $types->createNewUsingArray(['title' => 'Town']);
        self::assertSame(12, $created->getId());
        $this->assertRequest('POST', 'cityType', body: ['title' => 'Town']);

        $this->respondWith(['cityType' => $row]);
        $loaded = $types->getById($created->getId());
        self::assertSame('Town', $loaded->getTitle());
        $this->assertRequest('GET', 'cityType/12');

        $this->respondWith(['cityType' => ['id' => '12', 'title' => 'City']]);
        $updated = $types->updateUsingIdAndArray($loaded->getId(), ['title' => 'City']);
        self::assertSame('City', $updated->getTitle());
        $this->assertRequest('PUT', 'cityType/12', body: ['title' => 'City']);

        $this->respondWith(['id' => 12]);
        $types->delete($updated->getId());
        $this->assertRequest('DELETE', 'cityType/12');
    }

    public function testClientActiveRecordSupportsCrudAndOnlySendsChangedFields(): void
    {
        $clients = $this->gateway->getClient();
        $row = ['id' => '17', 'address' => 'Main Street'];
        $this->respondWith(['client' => [$row]], 201);
        $created = $clients->getNewEmpty()->setAddress('Main Street')->create();
        self::assertSame(17, $created->getId());
        $this->assertRequest('POST', 'client', body: ['address' => 'Main Street']);

        $this->respondWith(['client' => $row]);
        $loaded = $clients->getById($created->getId());
        self::assertSame('Main Street', $loaded->getAddress());
        $this->assertRequest('GET', 'client/17');

        $this->respondWith(['client' => $row + ['email' => 'client@example.test']]);
        $updated = $loaded->setEmail('client@example.test')->update();
        self::assertSame('client@example.test', $updated->getEmail());
        self::assertSame('Main Street', $updated->getAddress());
        $this->assertRequest('PUT', 'client/17', body: ['email' => 'client@example.test']);

        $this->respondWith(['id' => 17]);
        $updated->delete();
        $this->assertRequest('DELETE', 'client/17');
    }
}
