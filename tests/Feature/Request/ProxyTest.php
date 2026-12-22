<?php

namespace AlibabaCloud\Client\Tests\Feature\Request;

use PHPUnit\Framework\TestCase;
use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Exception\ServerException;
use AlibabaCloud\Client\Exception\ClientException;
use AlibabaCloud\Client\Tests\Mock\Services\Ecs\DescribeRegionsRequest;

/**
 * Class ProxyTest
 *
 * @package   AlibabaCloud\Client\Tests\Feature\Request
 * @coversDefaultClass \AlibabaCloud\Client\Request\RpcRequest
 */
class ProxyTest extends TestCase
{
    /** @before */
    protected function recordOptions()
    {
        AlibabaCloud::forgetHistory();
        AlibabaCloud::rememberHistory();
    }

    /**
     * @throws ServerException
     * @throws ClientException
     */
    public function testNoProxy()
    {
        // Setup
        $nameClient      = 'name';
        $regionId        = \AlibabaCloud\Client\env('REGION_ID', 'cn-hangzhou');
        $accessKeyId     = 'fixture-ACCESS_KEY_ID';
        $accessKeySecret = 'fixture-ACCESS_KEY_SECRET';

        // Test
        AlibabaCloud::accessKeyClient($accessKeyId, $accessKeySecret)
                    ->regionId($regionId)
                    ->name($nameClient);

        // Test
        AlibabaCloud::mockResponse(200, [], [
            'RequestId' => 'fixture',
            'Regions' => ['Region' => [['LocalName' => 'Hangzhou', 'RegionId' => 'cn-hangzhou']]],
        ]);
        $result = (new DescribeRegionsRequest())->client($nameClient)
                                                ->connectTimeout(25)
                                                ->timeout(30)
                                                ->request();

        // Assert
        $headers = $result->getHeaders();
        static::assertArrayNotHasKey('Via', $headers);
    }

    /**
     * @throws ServerException
     * @throws ClientException
     */
    public function testProxyWithoutPassword()
    {
        // Setup
        $nameClient      = 'name';
        $regionId        = \AlibabaCloud\Client\env('REGION_ID', 'cn-hangzhou');
        $accessKeyId     = 'fixture-ACCESS_KEY_ID';
        $accessKeySecret = 'fixture-ACCESS_KEY_SECRET';

        // Test
        AlibabaCloud::accessKeyClient($accessKeyId, $accessKeySecret)
                    ->regionId($regionId)
                    ->name($nameClient);

        // Test
        AlibabaCloud::mockResponse(200, [], [
            'RequestId' => 'fixture',
            'Regions' => ['Region' => [['LocalName' => 'Hangzhou', 'RegionId' => 'cn-hangzhou']]],
        ]);
        $result = (new DescribeRegionsRequest())->client($nameClient)
                                                ->connectTimeout(25)
                                                ->timeout(30)
                                                ->proxy([
                                                            'http' => 'http://localhost:8989',
                                                        ])
                                                ->request();

        // Assert
        static::assertSame('http://localhost:8989', AlibabaCloud::getHistory()[0]['options']['proxy']['http']);
        static::assertNotNull($result->RequestId);
        static::assertNotNull($result->Regions->Region[0]->LocalName);
        static::assertNotNull($result->Regions->Region[0]->RegionId);
    }

    /**
     * @throws ServerException
     * @throws ClientException
     */
    public function testProxyWithPassword()
    {
        // Setup
        $nameClient      = 'name';
        $regionId        = \AlibabaCloud\Client\env('REGION_ID', 'cn-hangzhou');
        $accessKeyId     = 'fixture-ACCESS_KEY_ID';
        $accessKeySecret = 'fixture-ACCESS_KEY_SECRET';

        // Test
        AlibabaCloud::accessKeyClient($accessKeyId, $accessKeySecret)
                    ->regionId($regionId)
                    ->name($nameClient);

        // Test
        AlibabaCloud::mockResponse(200, [], [
            'RequestId' => 'fixture',
            'Regions' => ['Region' => [['LocalName' => 'Hangzhou', 'RegionId' => 'cn-hangzhou']]],
        ]);
        $result = (new DescribeRegionsRequest())->client($nameClient)
                                                ->connectTimeout(25)
                                                ->timeout(30)
                                                ->proxy([
                                                            'http' => 'http://username:password@localhost:8989',
                                                        ])
                                                ->request();

        // Assert
        static::assertSame('http://username:password@localhost:8989',
            AlibabaCloud::getHistory()[0]['options']['proxy']['http']);
        static::assertNotNull($result->RequestId);
        static::assertNotNull($result->Regions->Region[0]->LocalName);
        static::assertNotNull($result->Regions->Region[0]->RegionId);
    }

    /**
     * @throws ClientException
     * @throws ServerException
     */
    public function testProxyNotSet()
    {
        AlibabaCloud::mockRequestException('cURL error 28: operation timed out',
            new \GuzzleHttp\Psr7\Request('POST', 'https://cdn.example.invalid/'));
        $this->expectException(ClientException::class);
        $reg = '/cURL error/';
        if (method_exists($this, 'expectExceptionMessageMatches')) {
            $this->expectExceptionMessageMatches($reg);
        } elseif (method_exists($this, 'expectExceptionMessageRegExp')) {
            $this->expectExceptionMessageRegExp($reg);
        }
        // Setup
        $nameClient      = 'name';
        $regionId        = \AlibabaCloud\Client\env('REGION_ID', 'cn-hangzhou');
        $accessKeyId     = 'fixture-ACCESS_KEY_ID';
        $accessKeySecret = 'fixture-ACCESS_KEY_SECRET';

        // Test
        AlibabaCloud::accessKeyClient($accessKeyId, $accessKeySecret)
                    ->regionId($regionId)
                    ->name($nameClient);

        // Assert
        (new DescribeRegionsRequest())->client($nameClient)
                                      ->connectTimeout(1)
                                      ->timeout(2)
                                      ->proxy([
                                                  'http' => 'http://localhost:55657',
                                              ])
                                      ->request();
    }

    /** @after */
    protected function clearResponses()
    {
        AlibabaCloud::cancelMock();
        AlibabaCloud::forgetHistory();
        AlibabaCloud::notRememberHistory();
    }
}
