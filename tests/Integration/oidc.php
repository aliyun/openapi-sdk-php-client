<?php

use AlibabaCloud\Client\AlibabaCloud;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

function callSts($client, $action, array $parameters = [])
{
    return AlibabaCloud::rpc(['query' => $parameters])
        ->client($client)
        ->product('Sts')
        ->version('2015-04-01')
        ->action($action)
        ->host('sts.aliyuncs.com')
        ->scheme('https')
        ->method('POST')
        ->request();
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
} catch (Throwable $error) {
    // Service errors may contain signed request parameters.
    fwrite(STDERR, "OIDC session verification failed\n");
    exit(1);
}
