<?php

use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Exception\ServerException;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

function callRpc($client, $product, $version, $host, $action, array $parameters = [])
{
    echo "Check $product $action\n";
    return AlibabaCloud::rpc(['query' => $parameters])
        ->client($client)
        ->product($product)
        ->version($version)
        ->action($action)
        ->host($host)
        ->scheme('https')
        ->method('POST')
        ->request();
}

function callSts($client, $action, array $parameters = [])
{
    return callRpc($client, 'Sts', '2015-04-01', 'sts.aliyuncs.com', $action, $parameters);
}

function verifyProducts($session)
{
    $ecs = callRpc('source', 'Ecs', '2014-05-26', 'ecs-cn-hangzhou.aliyuncs.com',
        'DescribeInstances', ['InstanceName' => $session]);
    if (!isset($ecs['Instances'], $ecs['TotalCount']) || $ecs['TotalCount'] < 0) {
        throw new RuntimeException('Invalid instance response');
    }

    $apis = callRpc('source', 'CloudAPI', '2016-07-14', 'apigateway.cn-hangzhou.aliyuncs.com',
        'DescribeApis', ['ApiName' => $session]);
    if (empty($apis['RequestId'])) {
        throw new RuntimeException('Missing API Gateway request ID');
    }

    $regions = callRpc('source', 'Rds', '2014-08-15', 'rds.aliyuncs.com', 'DescribeRegions');
    if (empty($regions['Regions']['RDSRegion'])) {
        throw new RuntimeException('Empty RDS region list');
    }

    $points = callRpc('source', 'Vpc', '2016-04-28', 'vpc.aliyuncs.com', 'DescribeAccessPoints');
    if (!isset($points['TotalCount']) || $points['TotalCount'] < 0) {
        throw new RuntimeException('Invalid VPC access point count');
    }

    foreach (['source', 'target'] as $client) {
        echo "Check ROS DescribeResourceTypes ($client)\n";
        $types = AlibabaCloud::roa()
            ->client($client)
            ->product('ROS')
            ->version('2015-09-01')
            ->action('DescribeResourceTypes')
            ->host('ros.aliyuncs.com')
            ->scheme('https')
            ->pathPattern('/resource_types')
            ->method('GET')
            ->request();
        if (empty($types['ResourceTypes'])) {
            throw new RuntimeException('Empty ROS resource type list');
        }
    }

    try {
        callRpc('source', 'Cdn', '2018-05-10', 'cdn.aliyuncs.com',
            'DescribeCdnCertificateDetail', ['CertName' => $session]);
        throw new RuntimeException('Expected a missing test certificate');
    } catch (ServerException $error) {
        // CDN uses this spelling. Authorization errors must fail the job.
        if ($error->getErrorCode() !== 'InvaildParameter'
            || $error->getErrorMessage() !== 'The parameter you provided is invalid.') {
            throw $error;
        }
    }
}

function verifySession($client, $role, $session)
{
    $identity = callSts($client, 'GetCallerIdentity');
    $expected = str_replace(':role/', ':assumed-role/', $role) . '/' . $session;
    $actual = str_replace('acs:sts::', 'acs:ram::', $identity['Arn']);
    if ($identity['IdentityType'] !== 'AssumedRoleUser' || strcasecmp($expected, $actual) !== 0) {
        throw new RuntimeException('Unexpected role session');
    }
}

try {
    AlibabaCloud::stsClient(
        getenv('ALIBABA_CLOUD_ACCESS_KEY_ID'),
        getenv('ALIBABA_CLOUD_ACCESS_KEY_SECRET'),
        getenv('ALIBABA_CLOUD_SECURITY_TOKEN')
    )->regionId('cn-hangzhou')->name('source');

    $session = getenv('ALIBABA_CLOUD_ROLE_SESSION_NAME');
    verifySession('source', getenv('ALIBABA_CLOUD_ROLE_ARN'), $session);

    $target = getenv('SDK_CI_TARGET_ROLE_ARN');
    $chained = $session . '-chain';
    $credentials = callSts('source', 'AssumeRole', [
        'RoleArn' => $target,
        'RoleSessionName' => $chained,
        'DurationSeconds' => 900,
        'ExternalId' => 'for-test',
    ])['Credentials'];

    AlibabaCloud::stsClient(
        $credentials['AccessKeyId'],
        $credentials['AccessKeySecret'],
        $credentials['SecurityToken']
    )->regionId('cn-hangzhou')->name('target');
    verifySession('target', $target, $chained);
    echo "Verified OIDC and chained AssumeRole sessions\n";
    verifyProducts($session);
    echo "Verified 7 live product calls\n";
} catch (Throwable $error) {
    // Service errors may contain signed request parameters.
    fwrite(STDERR, "Live SDK verification failed\n");
    exit(1);
}
