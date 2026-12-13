<?php
namespace AlibabaCloud\Client\Tests\Unit\Signature;

use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Signature\ModernSignature;
use AlibabaCloud\Client\Signature\ShaHmac1Signature;
use AlibabaCloud\Client\Credentials\AccessKeyCredential;
use AlibabaCloud\Client\Clients\Client;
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
        self::assertSame('v1', $client->getSignatureVersion());
        self::assertSame($signature, $client->getSignature());
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
        $request->resolveOption();
        self::assertArrayHasKey('Signature', $request->options['query']);
        $client->setSignatureVersion('v4');
        $request = AlibabaCloud::rpc()->setSysSignatureVersion('v1')->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
        $request->resolveOption();
        self::assertArrayHasKey('Signature', $request->options['query']);
    }

    public function testRpcAndRoaWithActualBodyAndClientOrRequestConfiguration()
    {
        foreach (['v3', 'v4'] as $version) {
            foreach (['rpc', 'roa'] as $style) {
                $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')->asDefaultClient();
                $client->setSignatureVersion($version)->setEndpointSuffix('example.test');
                $request = $style === 'rpc' ? AlibabaCloud::rpc() : AlibabaCloud::roa();
                $request->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.test-region-1.example.test')->method('POST');
                if ($style === 'roa') {
                    $request->pathPattern = '/fixtures/[name]';
                    $request->pathParameters['name'] = 'name/测试';
                }
                $request->options(['json' => ['text' => '测试'], 'query' => ['a-b' => '1', 'a/b' => '2'], 'headers' => ['X-Acs-Fixture' => ' first ', 'x-acs-fixture' => 'second']]);
                $request->resolveOption();
                $headers = $request->options['headers'];
                self::assertSame(hash('sha256', $request->options['body']), $headers['x-acs-content-sha256']);
                self::assertSame(base64_encode(md5($request->options['body'], true)), $headers['content-md5']);
                self::assertSame(['text' => '测试'], json_decode($request->options['body'], true));
                self::assertSame('application/json', $headers['content-type']);
                self::assertSame('first,second', $headers['x-acs-fixture']);
                self::assertSame(0, strpos($headers['authorization'], 'ACS' . substr($version, 1) . '-HMAC-SHA256'));
                if ($version === 'v4') {
                    self::assertNotFalse(strpos($headers['authorization'], '/test-region-1/FixtureProduct/aliyun_v4_request'));
                }
                self::assertArrayNotHasKey('Signature', $request->options['query']);
                self::assertArrayNotHasKey('json', $request->options);
                $before = $request->options['body'];
                $request->resolveOption();
                self::assertSame($before, $request->options['body']);
                $request->setSysSignatureVersion($version === 'v4' ? 'v3' : 'v4')->resolveOption();
                self::assertNotFalse(strpos($request->options['headers']['authorization'], $version === 'v4' ? 'ACS3' : 'ACS4'));
            }
        }
    }

    public function testFormRawMultipartAndInheritedPayloadAreSignedBeforeGuzzleRuns()
    {
        $client = AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')->asDefaultClient()->setSignatureVersion('v4');
        foreach ([['form_params' => ['text' => '测试+ /']], ['body' => "\0\xff\r\n"], ['multipart' => [['name' => 'text', 'contents' => '测试']]]] as $options) {
            $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')->method('POST')->options($options);
            $request->resolveOption();
            self::assertSame(hash('sha256', $request->options['body']), $request->options['headers']['x-acs-content-sha256']);
            self::assertArrayNotHasKey('multipart', $request->options);
            self::assertArrayNotHasKey('form_params', $request->options);
        }
        $client->options(['json' => ['inherited' => '测试']]);
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')->method('POST');
        $request->resolveOption();
        self::assertSame(['inherited' => '测试'], json_decode($request->options['body'], true));
        self::assertArrayNotHasKey('json', $request->options);
    }

    public function testStsRotationDoesNotRetainTheOldToken()
    {
        AlibabaCloud::stsClient('fixture-key', 'fixture-secret', 'fixture-token')->regionId('test-region-1')->asDefaultClient()->setSignatureVersion('v4');
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
        $request->resolveOption();
        self::assertSame('fixture-token', $request->options['headers']['x-acs-security-token']);
        self::assertArrayNotHasKey('SecurityToken', $request->options['query']);
        AlibabaCloud::accessKeyClient('next-key', 'next-secret')->regionId('test-region-1')->asDefaultClient()->setSignatureVersion('v4');
        $request->resolveOption();
        self::assertArrayNotHasKey('x-acs-security-token', $request->options['headers']);
        self::assertArrayNotHasKey('x-acs-accesskey-id', $request->options['headers']);
    }

    public function testSystemVersionDoesNotReplaceTheBusinessGetter()
    {
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')->asDefaultClient()->setSignatureVersion('v4');
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test')
            ->withSignatureVersion('callback-choice')->setSysSignatureVersion('v3');
        self::assertSame('callback-choice', $request->getSignatureVersion());
        $request->resolveOption();
        self::assertSame('callback-choice', $request->getSignatureVersion());
        self::assertSame('callback-choice', $request->options['query']['SignatureVersion']);
        self::assertSame('v3', $request->getSysSignatureVersion());
        self::assertSame(0, strpos($request->options['headers']['authorization'], 'ACS3-HMAC-SHA256'));
    }

    public function testXmlResponseFormatIsPreserved()
    {
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->regionId('test-region-1')->asDefaultClient()->setSignatureVersion('v4');
        $request = AlibabaCloud::rpc()->product('FixtureProduct')->version('2023-01-01')->action('FixtureAction')->host('fixture.example.test');
        $request->format = 'XML';
        $request->resolveOption();
        self::assertSame('application/xml', $request->options['headers']['accept']);
    }

    public function testSuffixAndInvalidConfiguration()
    {
        self::assertSame('test-region-1', ModernSignature::region('fixture.test-region-1.example.test', null, ' EXAMPLE.TEST '));
        self::assertSame('override', ModernSignature::region('fixture.example.test', 'override', null));
        self::assertSame('center', ModernSignature::region('unknown.example.invalid', null, 'example.test'));
        $this->expectException(\InvalidArgumentException::class);
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')->setSignatureVersion('v2');
    }
}
