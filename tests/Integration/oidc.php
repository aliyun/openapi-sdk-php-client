<?php

use AlibabaCloud\Client\AlibabaCloud;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
    $token = getenv('ALIBABA_CLOUD_SECURITY_TOKEN');
    if (!$token) {
        throw new RuntimeException('Missing session token');
    }
    AlibabaCloud::stsClient(
        getenv('ALIBABA_CLOUD_ACCESS_KEY_ID'),
        getenv('ALIBABA_CLOUD_ACCESS_KEY_SECRET'),
        $token
    )->regionId('cn-hangzhou')->asDefaultClient();

    $identity = AlibabaCloud::rpc()
        ->product('Sts')
        ->version('2015-04-01')
        ->action('GetCallerIdentity')
        ->host('sts.aliyuncs.com')
        ->scheme('https')
        ->method('POST')
        ->request();

    $role = str_replace(':role/', ':assumed-role/', getenv('ALIBABA_CLOUD_ROLE_ARN'));
    $expected = $role . '/' . getenv('ALIBABA_CLOUD_ROLE_SESSION_NAME');
    $actual = str_replace('acs:sts::', 'acs:ram::', $identity['Arn']);
    if ($identity['IdentityType'] !== 'AssumedRoleUser' || strcasecmp($expected, $actual) !== 0) {
        throw new RuntimeException('Unexpected role session');
    }
} catch (Throwable $error) {
    // Service errors may contain signed request parameters.
    fwrite(STDERR, "OIDC session verification failed\n");
    exit(1);
}
