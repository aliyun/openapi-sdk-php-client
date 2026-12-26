<?php

namespace AlibabaCloud\Client\Tests\Feature\Credentials;

use PHPUnit\Framework\TestCase;
use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Exception\ServerException;
use AlibabaCloud\Client\Exception\ClientException;
use AlibabaCloud\Client\Tests\Mock\Services\Vpc\DescribeVpcsRequest;
use AlibabaCloud\Client\Tests\Mock\Services\Dds\DescribeRegionsRequest;
use AlibabaCloud\Client\Tests\Mock\Services\Cdn\DescribeCdnServiceRequest;
use AlibabaCloud\Client\Tests\Mock\Services\Ecs\DescribeAccessPointsRequest;

/**
 * Class AccessKeyCredentialTest
 *
 * @package   AlibabaCloud\Client\Tests\Feature\Credentials
 */
class AccessKeyCredentialTest extends TestCase
{

    /**
     * @var string
     */
    private $clientName = 'AccessKeyCredentialTest';

    /**
     * @before
     * @throws ClientException
     */
    protected function initialize()
    {
        parent::setUp();
        $regionId = 'cn-hangzhou';
        $accessKeyId = 'fixture-ACCESS_KEY_ID';
        $accessKeySecret = 'fixture-ACCESS_KEY_SECRET';
        AlibabaCloud::accessKeyClient($accessKeyId, $accessKeySecret)
            ->regionId($regionId)
            ->name($this->clientName);
    }

    /**
     * @after
     * @throws ClientException
     */
    protected function finalize()
    {
        parent::tearDown();
        AlibabaCloud::cancelMock();
        AlibabaCloud::del($this->clientName);
    }

    /**
     * @throws ClientException
     * @throws ServerException
     */
    public function testEcs()
    {

        AlibabaCloud::mockResponse(200, [], ['AccessPointSet' => []]);
        $result = (new DescribeAccessPointsRequest())
            ->client($this->clientName)
            ->connectTimeout(25)
            ->timeout(30)
            ->request();

        static::assertArrayHasKey('AccessPointSet', $result);

    }

    /**
     * @throws ClientException
     * @throws ServerException
     */
    public function testDds()
    {

        AlibabaCloud::mockResponse(200, [], ['Regions' => []]);
        $result = (new DescribeRegionsRequest())
            ->client($this->clientName)
            ->connectTimeout(25)
            ->timeout(30)
            ->request();

        static::assertArrayHasKey('Regions', $result);

    }

    /**
     * @throws ClientException
     * @throws ServerException
     */
    public function testCdn()
    {

        AlibabaCloud::mockResponse(200, [], ['ChangingChargeType' => []]);
        $result = (new DescribeCdnServiceRequest())
            ->client($this->clientName)
            ->connectTimeout(25)
            ->timeout(30)
            ->request();

        static::assertArrayHasKey('ChangingChargeType', $result);

    }

    /**
     * @throws ClientException
     * @throws ServerException
     */
    public function testVpc()
    {

        AlibabaCloud::mockResponse(200, [], ['Vpcs' => []]);
        $result = (new DescribeVpcsRequest())
            ->client($this->clientName)
            ->connectTimeout(25)
            ->timeout(30)
            ->request();

        static::assertArrayHasKey('Vpcs', $result);

    }
}
