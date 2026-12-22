<?php

namespace AlibabaCloud\Client\Tests\Feature\Credentials;

use PHPUnit\Framework\TestCase;
use AlibabaCloud\Client\AlibabaCloud;
use GuzzleHttp\Psr7\Request;
use AlibabaCloud\Client\Exception\ClientException;
use AlibabaCloud\Client\Tests\Mock\Services\Dds\DescribeRegionsRequest;

/**
 * Class EcsRamRoleCredentialTest
 *
 * @package   AlibabaCloud\Client\Tests\Feature\Credentials
 */
class EcsRamRoleCredentialTest extends TestCase
{

    /**
     * @var string
     */
    private $clientName = 'EcsRamRoleCredentialTest';

    /**
     * Sets up the fixture, for example, open a network connection.
     * This method is called before a test is executed.
     *
     * @before
     * @throws ClientException
     */
    protected function initialize()
    {
        parent::setUp();
        $regionId = 'cn-hangzhou';
        $roleName = 'EcsRamRoleTest';
        AlibabaCloud::ecsRamRoleClient($roleName)
            ->regionId($regionId)
            ->name($this->clientName);
    }

    /**
     * Tears down the fixture, for example, close a network connection.
     * This method is called after a test is executed.
     *
     * @after
     * @throws ClientException
     */
    protected function finalize()
    {
        AlibabaCloud::cancelMock();
        parent::tearDown();
        AlibabaCloud::del($this->clientName);
    }

    /**
     * @throws ClientException
     */
    public function testGetSessionCredential()
    {
        AlibabaCloud::mockRequestException('Connection timed out', new Request('GET', 'http://metadata.example.test'));
        $this->expectException(ClientException::class);
        $this->expectExceptionMessage('Timeout or instance does not belong to Alibaba Cloud');
        (new DescribeRegionsRequest())->client($this->clientName)->request();
    }

    public function testMissingInstanceRole()
    {
        AlibabaCloud::mockResponse(404);
        $this->expectException(ClientException::class);
        $this->expectExceptionMessage('The role was not found in the instance');
        (new DescribeRegionsRequest())->client($this->clientName)->request();
    }
}
