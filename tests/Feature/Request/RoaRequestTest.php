<?php

namespace AlibabaCloud\Client\Tests\Feature\Request;

use PHPUnit\Framework\TestCase;
use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Tests\Mock\Services\Nlp\NlpRequest;

/**
 * Class RoaRequestTest
 *
 * @package   AlibabaCloud\Client\Tests\Feature\Request
 */
class RoaRequestTest extends TestCase
{
    const CLIENT_NAME = 'feature-common-roa-client';

    public function testRoa()
    {
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')
            ->regionId('cn-hangzhou')
            ->name(self::CLIENT_NAME);
        AlibabaCloud::mockResponse(200, [], ['services' => ['fixture-service']]);

        try {
            $result = AlibabaCloud::roa()
                ->client(self::CLIENT_NAME)
                ->host('cs.example.test')
                ->pathPattern('/clusters/[ClusterId]/services')
                ->method('GET')
                ->product('CS')
                ->version('2015-12-15')
                ->action('DescribeClusterServices')
                ->pathParameter('ClusterId', 'fixture-cluster')
                ->request();

            $sent = AlibabaCloud::getMock()->getLastRequest();
            self::assertSame('GET', $sent->getMethod());
            self::assertSame('/clusters/fixture-cluster/services', $sent->getUri()->getPath());
            self::assertSame(['fixture-service'], $result['services']);
        } finally {
            AlibabaCloud::cancelMock();
            AlibabaCloud::del(self::CLIENT_NAME);
        }
    }

    public function testRoaContent()
    {
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')
            ->regionId('cn-shanghai')
            ->name(self::CLIENT_NAME);
        AlibabaCloud::mockResponse(200, [], ['data' => [['word' => 'fixture']]]);

        try {
            $body = ['lang' => 'ZH', 'text' => '签名测试'];
            $result = (new NlpRequest())
                ->client(self::CLIENT_NAME)
                ->host('nlp.example.test')
                ->pathParameter('Domain', 'general')
                ->jsonBody($body)
                ->request();

            $sent = AlibabaCloud::getMock()->getLastRequest();
            self::assertSame('POST', $sent->getMethod());
            self::assertSame('/nlp/api/wordsegment/general', $sent->getUri()->getPath());
            self::assertSame($body, json_decode((string)$sent->getBody(), true));
            self::assertSame('fixture', $result['data'][0]['word']);
        } finally {
            AlibabaCloud::cancelMock();
            AlibabaCloud::del(self::CLIENT_NAME);
        }
    }

    public function testSearchImage()
    {
        AlibabaCloud::accessKeyClient('fixture-key', 'fixture-secret')
            ->regionId('cn-shanghai')
            ->name(self::CLIENT_NAME);
        $actions = [['PicName' => 'fixture.jpg']];
        AlibabaCloud::mockResponse(200, [], ['Actions' => $actions]);

        try {
            $content = file_get_contents(__DIR__ . '/ImageSearch.jpg');
            $result = AlibabaCloud::roa()
                ->client(self::CLIENT_NAME)
                ->host('imagesearch.example.test')
                ->product('ImageSearch')
                ->version('2019-03-25')
                ->method('POST')
                ->action('SearchImage')
                ->pathPattern('/v2/image/search')
                ->accept('application/json')
                ->contentType('application/x-www-form-urlencoded; charset=UTF-8')
                ->options(['form_params' => [
                    'InstanceName' => 'fixture-instance',
                    'PicContent' => base64_encode($content),
                    'Start' => 0,
                    'Num' => 10,
                ]])
                ->request();

            $sent = AlibabaCloud::getMock()->getLastRequest();
            parse_str((string)$sent->getBody(), $form);
            self::assertSame('POST', $sent->getMethod());
            self::assertSame('/v2/image/search', $sent->getUri()->getPath());
            self::assertSame('application/x-www-form-urlencoded; charset=UTF-8', $sent->getHeaderLine('Content-Type'));
            self::assertSame('fixture-instance', $form['InstanceName']);
            self::assertSame('0', $form['Start']);
            self::assertSame('10', $form['Num']);
            self::assertSame($content, base64_decode($form['PicContent'], true));
            self::assertSame($actions, $result['Actions']);
        } finally {
            AlibabaCloud::cancelMock();
            AlibabaCloud::del(self::CLIENT_NAME);
        }
    }
}
