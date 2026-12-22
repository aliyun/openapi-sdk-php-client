<?php
namespace AlibabaCloud\Client\Tests\Unit\Signature;

use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Signature\ModernSignature;
use AlibabaCloud\Client\Signature\ShaHmac1Signature;
use AlibabaCloud\Client\Credentials\AccessKeyCredential;
use AlibabaCloud\Client\Clients\AccessKeyClient;
use AlibabaCloud\Client\Clients\Client;
use AlibabaCloud\Client\Request\RpcRequest;
use AlibabaCloud\Client\Tests\Mock\Clients\LegacyEndpointSuffixClient;
use AlibabaCloud\Client\Tests\Mock\Clients\LegacySignatureVersionSetterClient;
use PHPUnit\Framework\TestCase;

class ModernSignatureTest extends TestCase
{
    public function testIndependentJavaVerifiedVectors()
    {
        $vectors = json_decode(file_get_contents(__DIR__ . '/../../fixtures/modern-signatures.json'), true);
        foreach ($vectors as $v) {
            foreach (['v3', 'v4'] as $version) {
                list($canonical, $signed, $query) = ModernSignature::canonical($v['method'], $v['path'], $v['query'],
                    $v['headers'], $v['headers']['x-acs-content-sha256'], $version);
                self::assertSame($v['expected'][$version]['canonical'], $canonical);
                self::assertSame($v['expected'][$version]['query'], $query);
                self::assertSame($v['expected'][$version]['authorization'], ModernSignature::authorization($version,
                    $v['key_id'], $v['secret'], $v['date'], $v['region'], $v['product'], $signed, $canonical));
            }
        }
    }

    public function testLegacyDefaultAndExplicitSignerAreUnchanged()
    {
        $signature = new ShaHmac1Signature();
        $client = new Client(new AccessKeyCredential('fixture-key', 'fixture-secret'), $signature);
        $client->regionId('test-region-1')->asDefaultClient();
        self::assertSame('v1', $client->getSysSignatureVersion());
        self::assertSame($signature, $client->getSignature());
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
        $request->resolveOption();
        self::assertArrayHasKey('Signature', $request->options['query']);
        $client->setSysSignatureVersion('v4');
        $request = AlibabaCloud::rpc()->setSysSignatureVersion('v1')->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
        $request->resolveOption();
        self::assertArrayHasKey('Signature', $request->options['query']);
    }

    public function testRpcAndRoaWithActualBodyAndClientOrRequestConfiguration()
    {
        foreach (['v3', 'v4'] as $version) {
            foreach (['rpc', 'roa'] as $style) {
                $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')->asDefaultClient();
                $client->setSysSignatureVersion($version)->setSysEndpointSuffix('example.test');
                $request = $style === 'rpc' ? AlibabaCloud::rpc() : AlibabaCloud::roa();
                $request->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.test-region-1.example.test')->method('POST');
                if ($style === 'roa') {
                    $request->pathPattern = '/fixtures/[name]';
                    $request->pathParameters['name'] = 'name/测试';
                }
                $request->options(['json' => ['text' => '测试'], 'query' => ['a-b' => '1', 'a/b' => '2'], 'headers' => ['X-Acs-Fixture' => ' first ', 'x-acs-fixture' => 'second']]);
                $sent = $this->sendAndCapture($request);
                $body = (string)$sent->getBody();
                self::assertSame(hash('sha256', $body), $sent->getHeaderLine('x-acs-content-sha256'));
                self::assertSame(base64_encode(md5($body, true)), $sent->getHeaderLine('Content-MD5'));
                self::assertSame(['text' => '测试'], json_decode($body, true));
                self::assertSame('application/json', $sent->getHeaderLine('Content-Type'));
                self::assertSame('first,second', $sent->getHeaderLine('x-acs-fixture'));
                $authorization = $sent->getHeaderLine('Authorization');
                self::assertSame(0, strpos($authorization, 'ACS' . substr($version, 1) . '-HMAC-SHA256'));
                if ($version === 'v4') {
                    self::assertNotFalse(strpos($authorization, '/test-region-1/FixtureProduct/aliyun_v4_request'));
                }
                self::assertSame(false, strpos($sent->getUri()->getQuery(), 'Signature='));
                self::assertArrayHasKey('json', $request->options);
                self::assertSame($body, (string)$this->sendAndCapture($request)->getBody());
                $request->setSysSignatureVersion($version === 'v4' ? 'v3' : 'v4');
                $other = $this->sendAndCapture($request);
                self::assertSame(0, strpos($other->getHeaderLine('Authorization'), $version === 'v4' ? 'ACS3' : 'ACS4'));
            }
        }
    }

    public function testFormRawMultipartAndInheritedPayloadAreSignedBeforeGuzzleRuns()
    {
        $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')->asDefaultClient()->setSysSignatureVersion('v4');
        foreach ([['form_params' => ['text' => '测试+ /']], ['body' => "\0\xff\r\n"], ['multipart' => [['name' => 'text', 'contents' => '测试']]]] as $options) {
            $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')->method('POST')->options($options);
            $sent = $this->sendAndCapture($request);
            self::assertSame(hash('sha256', (string)$sent->getBody()), $sent->getHeaderLine('x-acs-content-sha256'));
        }
        $client->options(['json' => ['inherited' => '测试']]);
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')->method('POST');
        self::assertSame(['inherited' => '测试'], json_decode((string)$this->sendAndCapture($request)->getBody(), true));
        self::assertArrayNotHasKey('json', $request->options);
    }

    public function testStsRotationDoesNotRetainTheOldToken()
    {
        AlibabaCloud::stsClient('fixture-key', 'fixture-secret', 'fixture-token')->regionId('test-region-1')->asDefaultClient()->setSysSignatureVersion('v4');
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
        $sent = $this->sendAndCapture($request);
        self::assertSame('fixture-token', $sent->getHeaderLine('x-acs-security-token'));
        self::assertSame(false, strpos($sent->getUri()->getQuery(), 'SecurityToken'));
        AlibabaCloud::accessKeyClient('next-key', 'next-secret')->regionId('test-region-1')->asDefaultClient()->setSysSignatureVersion('v4');
        $sent = $this->sendAndCapture($request);
        self::assertFalse($sent->hasHeader('x-acs-security-token'));
        self::assertFalse($sent->hasHeader('x-acs-accesskey-id'));
    }

    public function testSystemVersionDoesNotReplaceTheBusinessGetter()
    {
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')->asDefaultClient()->setSysSignatureVersion('v4');
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')
            ->withSignatureVersion('callback-choice')->setSysSignatureVersion('v3');
        $sent = $this->sendAndCapture($request);
        parse_str($sent->getUri()->getQuery(), $query);
        self::assertSame('callback-choice', $request->getSignatureVersion());
        self::assertSame('callback-choice', $query['SignatureVersion']);
        self::assertSame('v3', $request->getSysSignatureVersion());
        self::assertSame(0, strpos($sent->getHeaderLine('Authorization'), 'ACS3-HMAC-SHA256'));
    }

    public function testXmlResponseFormatIsPreserved()
    {
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')->asDefaultClient()->setSysSignatureVersion('v4');
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
        $request->format = 'XML';
        self::assertSame('application/xml', $this->sendAndCapture($request)->getHeaderLine('Accept'));
    }

    public function testSuffixAndInvalidConfiguration()
    {
        self::assertSame('test-region-1', ModernSignature::region('fixture.test-region-1.example.test', null, ' EXAMPLE.TEST '));
        self::assertSame('override', ModernSignature::region('fixture.example.test', 'override', null));
        self::assertSame('center', ModernSignature::region('unknown.example.invalid', null, 'example.test'));
        $this->expectException(\InvalidArgumentException::class);
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->setSysSignatureVersion('v2');
    }

    public function testLegacyClientSubclassCanStillSetItsOwnEndpointSuffix()
    {
        self::assertFalse(method_exists(Client::class, 'setEndpointSuffix'));
        $class = PHP_VERSION_ID >= 70000 ? LegacyEndpointSuffixClient::class : Client::class;
        $client = new $class(new AccessKeyCredential('fixture-key', 'fixture-secret'), new ShaHmac1Signature());
        if (PHP_VERSION_ID >= 70000) {
            self::assertSame($client, $client->setEndpointSuffix('routing.example.test'));
            self::assertSame('routing.example.test', $client->legacySuffix);
        }
        $client->setSysEndpointSuffix('system.example.test')->regionId('test-region-1')->name(__METHOD__);
        AlibabaCloud::mockResponse(200, [], ['RequestId' => 'fixture-request']);
        try {
            $result = AlibabaCloud::rpc()->client(__METHOD__)->product('FixtureProduct')
                ->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')->request();
            parse_str(AlibabaCloud::getMock()->getLastRequest()->getUri()->getQuery(), $query);
            self::assertSame('fixture-request', $result['RequestId']);
            self::assertArrayHasKey('Signature', $query);
            self::assertSame('system.example.test', $client->getSysEndpointSuffix());
        } finally {
            AlibabaCloud::cancelMock();
            AlibabaCloud::del(__METHOD__);
        }
    }

    public function testLegacyClientCanDeclareATypedSignatureVersionSetter()
    {
        if (PHP_VERSION_ID < 70000) {
            self::assertFalse(method_exists(Client::class, 'setSignatureVersion'));
            return;
        }

        $client = new LegacySignatureVersionSetterClient('fixture-key', 'fixture-secret');
        self::assertNull($client->businessVersion);
        self::assertSame($client, $client->setSignatureVersion('v4'));
        self::assertSame('v4', $client->businessVersion);
        $client->regionId('test-region-1')->name(__METHOD__);
        try {
            $request = AlibabaCloud::rpc()->client(__METHOD__)->product('FixtureProduct')
                ->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
            $sent = $this->sendAndCapture($request);
            parse_str($sent->getUri()->getQuery(), $query);
            self::assertSame('JSON', $query['Format']);
            self::assertArrayHasKey('Signature', $query);
            self::assertFalse($sent->hasHeader('Authorization'));
        } finally {
            AlibabaCloud::del(__METHOD__);
        }
    }

    public function testLegacyClientBusinessGetterDoesNotSelectTheSigningProtocol()
    {
        $client = new LegacySignatureVersionGetterClient('fixture-key', 'fixture-secret');
        $client->regionId('test-region-1')->name(__METHOD__);
        try {
            $request = AlibabaCloud::rpc()->client(__METHOD__)->product('FixtureProduct')
                ->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
            $sent = $this->sendAndCapture($request);
            parse_str($sent->getUri()->getQuery(), $query);
            self::assertSame('JSON', $query['Format']);
            self::assertArrayHasKey('Signature', $query);
            self::assertFalse($sent->hasHeader('Authorization'));

            foreach (['v3' => 'ACS3-HMAC-SHA256', 'v4' => 'ACS4-HMAC-SHA256'] as $version => $algorithm) {
                self::assertSame($client, $client->setSysSignatureVersion($version));
                $sent = $this->sendAndCapture($request);
                parse_str($sent->getUri()->getQuery(), $query);
                self::assertArrayNotHasKey('Format', $query);
                self::assertArrayNotHasKey('Signature', $query);
                self::assertSame('2023-01-01', $sent->getHeaderLine('x-acs-version'));
                self::assertStringStartsWith($algorithm, $sent->getHeaderLine('Authorization'));
                self::assertSame('v3', $client->getSignatureVersion());
            }
        } finally {
            AlibabaCloud::del(__METHOD__);
        }
    }

    public function testSignedRpcQueryIsSentVerbatimOnSyncAndAsyncRequests()
    {
        $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')
            ->options(['query' => ['Inherited' => false]])->name(__METHOD__);
        AlibabaCloud::mockResponse();
        AlibabaCloud::mockResponse();
        AlibabaCloud::mockResponse();
        AlibabaCloud::mockResponse();
        try {
            foreach (['v3', 'v4'] as $version) {
                $client->setSysSignatureVersion($version);
                $request = AlibabaCloud::rpc()->client(__METHOD__)->product('FixtureProduct')
                    ->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')
                    ->options(['query' => ['Enabled' => true, 'Marker' => 'a + b']]);
                $expected = 'Enabled=true&Inherited=false&Marker=a%20%2B%20b&RegionId=test-region-1';

                $request->request();
                self::assertSame($expected, AlibabaCloud::getMock()->getLastRequest()->getUri()->getQuery());

                $request->requestAsync()->wait();
                self::assertSame($expected, AlibabaCloud::getMock()->getLastRequest()->getUri()->getQuery());
            }
        } finally {
            AlibabaCloud::cancelMock();
            AlibabaCloud::del(__METHOD__);
        }
    }

    public function testRoaMergesOriginalDataBeforeEncodingAndSigningTheBody()
    {
        $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')
            ->options(['form_params' => ['inherited' => 'client']])->name(__METHOD__);
        for ($i = 0; $i < 4; $i++) {
            AlibabaCloud::mockResponse();
        }
        try {
            foreach (['v3', 'v4'] as $version) {
                $client->setSysSignatureVersion($version);
                foreach (['application/json', 'application/x-www-form-urlencoded'] as $contentType) {
                    $request = AlibabaCloud::roa()->client(__METHOD__)->method('POST')->pathPattern('/fixtures')
                        ->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')
                        ->host('fixture.example.test')->contentType($contentType)
                        ->options(['form_params' => ['mode' => 'current']]);
                    $request->data = ['mode' => 'old', 'name' => 'existing-name', 'inherited' => 'old'];
                    $request->request();

                    $sent = AlibabaCloud::getMock()->getLastRequest();
                    $body = (string)$sent->getBody();
                    if ($contentType === 'application/json') {
                        $params = json_decode($body, true);
                    } else {
                        parse_str($body, $params);
                    }
                    self::assertSame(['mode' => 'current', 'name' => 'existing-name', 'inherited' => 'client'], $params);
                    self::assertSame(hash('sha256', $body), $sent->getHeaderLine('x-acs-content-sha256'));
                    self::assertSame(base64_encode(md5($body, true)), $sent->getHeaderLine('Content-MD5'));
                }
            }
        } finally {
            AlibabaCloud::cancelMock();
            AlibabaCloud::del(__METHOD__);
        }
    }
    public function testReusedRpcFormIsRebuiltOnEachSyncAndAsyncSend()
    {
        $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')
            ->regionId('test-region-1')->name('form-reuse');
        try {
            foreach (['v1', 'v3', 'v4'] as $version) {
                $client->setSysSignatureVersion($version);
                foreach ([false, true] as $async) {
                    $request = AlibabaCloud::rpc()->client('form-reuse')->method('POST')
                        ->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')
                        ->host('fixture.example.test');
                    foreach (['first', 'second'] as $value) {
                        $request->options(['form_params' => ['Value' => $value]]);
                        $sent = $this->sendAndCapture($request, $async);
                        $body = (string)$sent->getBody();
                        parse_str($body, $form);
                        self::assertSame($value, $form['Value']);
                        if ($version === 'v1') {
                            self::assertNotFalse(strpos($body, 'Signature='));
                        } else {
                            self::assertSame('Value=' . $value, $body);
                            self::assertSame(hash('sha256', $body), $sent->getHeaderLine('x-acs-content-sha256'));
                            self::assertSame(base64_encode(md5($body, true)), $sent->getHeaderLine('Content-MD5'));
                            self::assertArrayNotHasKey('body', $request->options);
                        }
                    }
                }
            }
        } finally {
            AlibabaCloud::del('form-reuse');
        }
    }

    public function testExplicitRawBodyTakesPrecedenceOnRepeatedSends()
    {
        $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')
            ->regionId('test-region-1')->name('raw-reuse');
        try {
            foreach (['v3', 'v4'] as $version) {
                $client->setSysSignatureVersion($version);
                $request = AlibabaCloud::rpc()->client('raw-reuse')->method('POST')
                    ->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')
                    ->host('fixture.example.test')
                    ->options(['body' => 'fixture raw body', 'form_params' => ['Value' => 'first']]);
                foreach ([false, true] as $async) {
                    $sent = $this->sendAndCapture($request, $async);
                    self::assertSame('fixture raw body', (string)$sent->getBody());
                    self::assertSame(hash('sha256', 'fixture raw body'), $sent->getHeaderLine('x-acs-content-sha256'));
                    $request->options(['form_params' => ['Value' => 'second']]);
                }
            }
        } finally {
            AlibabaCloud::del('raw-reuse');
        }
    }

    public function testRpcRequestCanSwitchFromLegacyToV4AndBack()
    {
        AlibabaCloud::accessKeyClient('old-key', 'fixture-secret')->regionId('old-region')->name('legacy-reuse');
        AlibabaCloud::accessKeyClient('new-key', 'fixture-secret')->regionId('new-region')
            ->setSysSignatureVersion('v4')->name('modern-reuse');
        try {
            foreach (['GET', 'POST'] as $method) {
                foreach ([false, true] as $async) {
                    $request = AlibabaCloud::rpc()->method($method)->product('FixtureProduct')
                        ->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')
                        ->options(['query' => ['Filter' => 'fixture-filter']]);
                    if ($method === 'POST') {
                        $request->options(['form_params' => ['Value' => 'fixture-value']]);
                    }
                    foreach (['legacy-reuse', 'modern-reuse', 'legacy-reuse'] as $clientName) {
                        $sent = $this->sendAndCapture($request->client($clientName), $async);
                        parse_str($sent->getUri()->getQuery(), $query);
                        parse_str((string)$sent->getBody(), $form);

                        if ($clientName === 'modern-reuse') {
                            self::assertSame(['Filter' => 'fixture-filter', 'RegionId' => 'new-region'], $query);
                            self::assertSame($method === 'POST' ? ['Value' => 'fixture-value'] : [], $form);
                            $authorization = $sent->getHeaderLine('Authorization');
                            self::assertStringStartsWith('ACS4-HMAC-SHA256 Credential=new-key/', $authorization);
                            self::assertNotFalse(strpos($authorization, '/new-region/FixtureProduct/aliyun_v4_request'));
                        } else {
                            $signed = $method === 'POST' ? $form : $query;
                            self::assertSame('old-region', $signed['RegionId']);
                            self::assertSame('old-key', $signed['AccessKeyId']);
                            self::assertSame('fixture-filter', $signed['Filter']);
                            self::assertNotEmpty($signed['Signature']);
                            self::assertFalse($sent->hasHeader('Authorization'));
                            if ($method === 'POST') {
                                self::assertSame([], $query);
                                self::assertSame('fixture-value', $form['Value']);
                            } else {
                                self::assertSame([], $form);
                            }
                        }
                    }
                    self::assertSame(['Filter' => 'fixture-filter'], $request->options['query']);
                }
            }
        } finally {
            AlibabaCloud::del('legacy-reuse');
            AlibabaCloud::del('modern-reuse');
        }
    }

    public function testLegacySyncAndAsyncKeepTheOriginalNonCloneableRequest()
    {
        $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')
            ->regionId('test-region-1')->name('non-cloneable-request');
        $request = new NonCloneableRpcRequest();
        $request->client('non-cloneable-request')->product('FixtureProduct')
            ->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
        try {
            self::assertSame('v1', $client->getSysSignatureVersion());
            foreach ([false, true] as $async) {
                AlibabaCloud::mockResponse(200, [], ['RequestId' => 'fixture-request']);
                try {
                    $result = $async ? $request->requestAsync()->wait() : $request->request();
                    self::assertSame('fixture-request', $result->RequestId);
                    self::assertSame($request, $result->getRequest());
                    $sent = AlibabaCloud::getMock()->getLastRequest();
                    parse_str($sent->getUri()->getQuery(), $query);
                    self::assertSame('subclass', $query['FixtureParameter']);
                    self::assertNotEmpty($query['Signature']);
                    self::assertFalse($sent->hasHeader('Authorization'));
                } finally {
                    AlibabaCloud::cancelMock();
                }
            }
        } finally {
            AlibabaCloud::del('non-cloneable-request');
        }
    }

    public function testOverlappingAsyncRoaRequestsKeepTheirOwnResponseFormatAndUri()
    {
        $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')
            ->regionId('test-region-1')->name('async-response-format');
        try {
            foreach (['v3', 'v4'] as $version) {
                $client->setSysSignatureVersion($version);
                $request = AlibabaCloud::roa()->client('async-response-format')->product('FixtureProduct')
                    ->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')
                    ->pathPattern('/fixtures/[name]');
                AlibabaCloud::mockResponse(200, ['Content-Type' => 'application/json'], ['RequestId' => 'in-flight-json']);
                AlibabaCloud::mockResponse(200, ['Content-Type' => 'application/xml'], '<Result><RequestId>next-xml</RequestId></Result>');
                try {
                    $json = $request->format('JSON')->pathParameter('name', 'json')->requestAsync();
                    $jsonSent = AlibabaCloud::getMock()->getLastRequest();
                    $xml = $request->format('XML')->pathParameter('name', 'xml')->requestAsync();
                    $xmlSent = AlibabaCloud::getMock()->getLastRequest();
                    self::assertSame('application/json', $jsonSent->getHeaderLine('Accept'));
                    self::assertSame('application/xml', $xmlSent->getHeaderLine('Accept'));
                    $xmlResult = $xml->wait();
                    $jsonResult = $json->wait();
                    self::assertSame('in-flight-json', $jsonResult->RequestId);
                    self::assertSame('next-xml', $xmlResult->RequestId);
                    self::assertSame($request, $jsonResult->getRequest());
                    self::assertSame($request, $xmlResult->getRequest());
                    self::assertSame((string)$jsonSent->getUri(), (string)$jsonResult->getRequestUri());
                    self::assertSame((string)$xmlSent->getUri(), (string)$xmlResult->getRequestUri());
                    self::assertSame('/fixtures/xml', $request->uri->getPath());
                } finally {
                    AlibabaCloud::cancelMock();
                }
            }
        } finally {
            AlibabaCloud::del('async-response-format');
        }
    }

    public function testLegacyRoaResultExposesTheSentPathAndKeepsUriPerResponse()
    {
        $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')
            ->regionId('test-region-1')->name('legacy-response-uri');
        $request = AlibabaCloud::roa()->client('legacy-response-uri')->product('FixtureProduct')
            ->version('2023-01-01')->pathPattern('/fixtures/[name]');
        $request->endpointMap = ['test-region-1' => 'one.example.test', 'test-region-2' => 'two.example.test'];
        try {
            self::assertSame('v1', $client->getSysSignatureVersion());
            AlibabaCloud::mockResponse();
            AlibabaCloud::mockResponse();
            $request->pathParameter('name', 'item');
            $first = $request->request();
            $firstSent = AlibabaCloud::getMock()->getLastRequest();
            self::assertSame($request, $first->getRequest());
            self::assertSame('/fixtures/item', $firstSent->getUri()->getPath());
            self::assertSame($firstSent->getUri()->getPath(), $first->getRequest()->uri->getPath());

            $client->regionId('test-region-2');
            $request->scheme('https')->pathParameter('name', 'next');
            $second = $request->request();
            $secondSent = AlibabaCloud::getMock()->getLastRequest();
            self::assertSame('one.example.test', $firstSent->getUri()->getHost());
            self::assertSame('two.example.test', $secondSent->getUri()->getHost());
            self::assertSame('/fixtures/next', $second->getRequest()->uri->getPath());
            self::assertSame((string)$firstSent->getUri(), (string)$first->getRequestUri());
            self::assertSame((string)$secondSent->getUri(), (string)$second->getRequestUri());
        } finally {
            AlibabaCloud::cancelMock();
            AlibabaCloud::del('legacy-response-uri');
        }
    }

    private function sendAndCapture($request, $async = false)
    {
        AlibabaCloud::mockResponse();
        try {
            if ($async) {
                $request->requestAsync()->wait();
            } else {
                $request->request();
            }
            return AlibabaCloud::getMock()->getLastRequest();
        } finally {
            AlibabaCloud::cancelMock();
        }
    }
}

class LegacySignatureVersionGetterClient extends AccessKeyClient
{
    public function getSignatureVersion()
    {
        return 'v3';
    }
}

class NonCloneableRpcRequest extends RpcRequest
{
    private function __clone()
    {
    }

    public function resolveParameter()
    {
        $this->options['query']['FixtureParameter'] = 'subclass';
        parent::resolveParameter();
    }
}
