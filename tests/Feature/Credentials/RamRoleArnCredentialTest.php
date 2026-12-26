<?php

namespace AlibabaCloud\Client\Tests\Feature\Credentials;

use PHPUnit\Framework\TestCase;
use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Exception\ClientException;
use AlibabaCloud\Client\Tests\Mock\Services\Ecs\DescribeAccessPointsRequest;

/**
 * Class RamRoleArnCredentialTest
 *
 * @package   AlibabaCloud\Client\Tests\Feature\Credentials
 */
class RamRoleArnCredentialTest extends TestCase
{

    /**
     * @var string
     */
    private $clientName = 'RamRoleArnCredentialTest';

    /**
     * @before
     * @throws ClientException
     */
    protected function initialize()
    {
        parent::setUp();
        AlibabaCloud::mockResponse(200, [], ['Credentials' => [
            'AccessKeyId' => 'temporary-id',
            'AccessKeySecret' => 'temporary-secret',
            'SecurityToken' => 'temporary-token',
            'Expiration' => '2099-01-01T00:00:00Z',
        ]]);
        AlibabaCloud::mockResponse(200, [], ['AccessPointSet' => []]);
        $regionId = 'cn-hangzhou';
        $accessKeyId = 'fixture-ACCESS_KEY_ID';
        $accessKeySecret = 'fixture-ACCESS_KEY_SECRET';
        $roleArn = 'acs:ram::123:role/test';
        $roleSessionName = 'role_session_name';
        $policy = '{
    "Version": "1",
    "Statement": [
        {
            "Effect": "Allow",
            "Action": "ecs:Describe*",
            "Resource": "acs:ecs:cn-hangzhou:*:*"
        },
        {
            "Effect": "Allow",
            "Action": [
                "oss:ListObjects",
                "oss:GetObject"
            ],
            "Resource": [
                "acs:oss:*:*:mybucket",
                "acs:oss:*:*:mybucket/*"
            ],
            "Condition":{
                "IpAddress": {
                    "acs:SourceIp": ["42.120.88.10", "42.120.66.0/24"]
                }
            }
        }
    ]
}';
        AlibabaCloud::ramRoleArnClient(
            $accessKeyId,
            $accessKeySecret,
            $roleArn,
            $roleSessionName,
            $policy
        )->regionId($regionId)->name($this->clientName);
    }

    /**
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
    public function testEcs()
    {

        $result = (new DescribeAccessPointsRequest())
            ->client($this->clientName)
            ->connectTimeout(25)
            ->timeout(30)
            ->request();
        static::assertTrue(isset($result['AccessPointSet']));

    }

    /**
     * @throws ClientException
     */
    public function testPolicyAsArray()
    {
        $regionId = 'cn-hangzhou';
        $accessKeyId = 'fixture-array-id';
        $accessKeySecret = 'fixture-ACCESS_KEY_SECRET';
        $roleArn = 'acs:ram::123:role/array';
        $roleSessionName = 'role_session_name';
        $policy = [
            'Version' => '1',
            'Statement' => [

            ],
        ];
        AlibabaCloud::ramRoleArnClient(
            $accessKeyId,
            $accessKeySecret,
            $roleArn,
            $roleSessionName,
            $policy
        )->regionId($regionId)->name($this->clientName);
        $result = (new DescribeAccessPointsRequest())
            ->client($this->clientName)
            ->connectTimeout(25)
            ->timeout(30)
            ->request();
        static::assertTrue(isset($result['AccessPointSet']));

    }
}
