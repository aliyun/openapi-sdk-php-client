<?php

namespace AlibabaCloud\Client\Signature;

use AlibabaCloud\Client\Credentials\BearerTokenCredential;
use AlibabaCloud\Client\Credentials\StsCredential;
use AlibabaCloud\Client\Request\RpcRequest;
use AlibabaCloud\Client\Request\RoaRequest;
use AlibabaCloud\Client\Support\Arrays;
use AlibabaCloud\Client\Support\Sign;

/** Opt-in ACS3/ACS4 HMAC-SHA256 signing. Legacy SignatureInterface implementations remain unchanged. */
class ModernSignature
{
    public static function region($endpoint, $region, $suffix)
    {
        if ($region !== null && $region !== '') {
            return $region;
        }
        $suffix = trim($suffix === null ? '' : $suffix);
        $suffix = $suffix === '' ? trim(getenv('ALIBABA_CLOUD_ENDPOINT_SUFFIX')) : $suffix;
        $suffix = $suffix === '' ? 'aliyuncs.com' : strtolower($suffix);
        $host = explode(':', $endpoint)[0];
        foreach ([$suffix, 'aliyuncs.com', 'aliyuncs.alibaba'] as $domain) {
            if (substr($host, -strlen($domain) - 1) === '.' . $domain) {
                $host = substr($host, 0, -strlen($domain) - 1);
                break;
            }
        }
        $nodes = explode('.', $host);
        return count($nodes) === 2 ? $nodes[1] : 'center';
    }

    public static function canonical($method, $path, array $query, array $headers, $payloadHash, $version)
    {
        ksort($query, SORT_STRING);
        $encoded = [];
        foreach ($query as $key => $value) {
            $encoded[rawurlencode($key)] = rawurlencode($value === null ? '' : RpcRequest::boolToString($value));
        }
        if ($version === 'v4') {
            ksort($encoded, SORT_STRING);
        }
        $pairs = [];
        foreach ($encoded as $key => $value) {
            $pairs[] = $key . '=' . $value;
        }
        $signed = [];
        foreach ($headers as $name => $value) {
            if (strpos($name, 'x-acs-') === 0 || $name === 'host' || $name === 'content-type') {
                $signed[$name] = $value;
            }
        }
        ksort($signed, SORT_STRING);
        $canonicalHeaders = '';
        foreach ($signed as $name => $value) {
            $canonicalHeaders .= $name . ':' . $value . "\n";
        }
        $queryString = implode('&', $pairs);
        $signedHeaders = implode(';', array_keys($signed));
        return [$method . "\n" . ($path ?: '/') . "\n" . $queryString . "\n" . $canonicalHeaders .
                "\n" . $signedHeaders . "\n" . $payloadHash, $signedHeaders, $queryString];
    }

    public static function authorization($version, $id, $secret, $date, $region, $product, $signed, $canonical)
    {
        $algorithm = $version === 'v4' ? 'ACS4-HMAC-SHA256' : 'ACS3-HMAC-SHA256';
        $scope = '';
        $key = $secret;
        if ($version === 'v4') {
            $parts = [$date, $region, $product, 'aliyun_v4_request'];
            $key = 'aliyun_v4' . $secret;
            foreach ($parts as $part) {
                $key = hash_hmac('sha256', $part, $key, true);
            }
            $scope = '/' . implode('/', $parts);
        }
        $signature = hash_hmac('sha256', $algorithm . "\n" . hash('sha256', $canonical), $key);
        $auth = $algorithm . ' Credential=' . $id . $scope;
        return $version === 'v4' ? $auth . ',SignedHeaders=' . $signed . ',Signature=' . $signature
            : $auth . ',Signature=' . $signature . ',SignedHeaders=' . $signed;
    }

    public static function apply($request, $version, $credential)
    {
        if ($version === 'v4' && !$request->product) {
            throw new \InvalidArgumentException('Signature V4 requires the request product code');
        }
        $headers = [];
        foreach (isset($request->options['headers']) ? $request->options['headers'] : [] as $key => $value) {
            $key = strtolower($key);
            if ($value === null) {
                continue;
            }
            $value = is_array($value) ? implode(',', $value) : trim($value);
            $headers[$key] = isset($headers[$key]) ? $headers[$key] . ',' . $value : $value;
        }
        if (!isset($headers['accept'])) {
            $headers['accept'] = \AlibabaCloud\Client\Accept::create($request->format)->toString();
        }
        unset($headers['authorization'], $headers['x-acs-content-sm3']);
        $options = &$request->options;
        $bodyRegion = isset($options['form_params']['RegionId']);
        if (!isset($options['body']) && isset($options['multipart'])) {
            // Serialize the boundary and bytes once for this transmission.
            $stream = new \GuzzleHttp\Psr7\MultipartStream($options['multipart']);
            $options['body'] = (string)$stream;
            $headers['content-type'] = 'multipart/form-data; boundary=' . $stream->getBoundary();
        } elseif (!isset($options['body']) && isset($options['json'])) {
            $options['body'] = json_encode($options['json']);
            if ($options['body'] === false) {
                throw new \InvalidArgumentException('Unable to encode JSON body');
            }
            $headers['content-type'] = isset($headers['content-type']) ? $headers['content-type'] : 'application/json';
        } elseif (isset($options['form_params']) && !isset($options['body'])) {
            $params = $request instanceof RoaRequest
                ? Arrays::merge([$request->data, $options['form_params']])
                : $options['form_params'];
            if (isset($headers['content-type']) && stripos($headers['content-type'], 'application/json') !== false) {
                $options['body'] = json_encode($params);
                if ($options['body'] === false) {
                    throw new \InvalidArgumentException('Unable to encode JSON body');
                }
            } else {
                $options['body'] = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
                $headers['content-type'] = 'application/x-www-form-urlencoded';
            }
        }
        unset($options['form_params'], $options['json'], $options['multipart']);
        if (isset($options['body'])) {
            if (is_resource($options['body'])) {
                $stream = $options['body'];
                $position = stream_get_meta_data($stream)['seekable'] ? ftell($stream) : false;
                $options['body'] = stream_get_contents($stream);
                if ($position !== false) {
                    fseek($stream, $position);
                }
            } else {
                $options['body'] = (string)$options['body'];
            }
            $headers['content-type'] = isset($headers['content-type']) ? $headers['content-type'] : 'application/octet-stream';
            $headers['content-md5'] = base64_encode(md5($options['body'], true));
        }
        $body = isset($options['body']) ? $options['body'] : '';
        $headers['host'] = $request->uri->getAuthority();
        $headers['x-acs-date'] = gmdate('Y-m-d\TH:i:s\Z');
        $headers['x-acs-signature-nonce'] = Sign::uuid($request->product . $request->action);
        $headers['x-acs-version'] = $request->version;
        if ($request->action !== null) {
            $headers['x-acs-action'] = $request->action;
        }
        $headers['x-acs-content-sha256'] = hash('sha256', $body);
        if ($credential instanceof StsCredential && $credential->getSecurityToken()) {
            $headers['x-acs-accesskey-id'] = $credential->getAccessKeyId();
            $headers['x-acs-security-token'] = $credential->getSecurityToken();
        }
        $region = $request->regionId;
        $region = $region === null ? $request->httpClient()->regionId : $region;
        $region = $region === null ? \AlibabaCloud\Client\AlibabaCloud::getDefaultRegionId() : $region;
        $query = isset($options['query']) ? $options['query'] : [];
        if ($request instanceof RpcRequest && $region !== null && $region !== '' && !isset($query['RegionId']) && !$bodyRegion) {
            $query['RegionId'] = $region;
        }
        $path = $request instanceof RoaRequest ? $request->pathPattern : '/';
        if ($request instanceof RoaRequest) {
            foreach ($request->pathParameters as $name => $value) {
                $path = str_replace('[' . $name . ']', rawurlencode($value), $path);
            }
        }
        $request->uri = $request->uri->withPath($path ?: '/');
        list($canonical, $signed, $queryString) = self::canonical($request->method, $request->uri->getPath(), $query,
            $headers, $headers['x-acs-content-sha256'], $version);
        if ($credential instanceof BearerTokenCredential) {
            $headers['authorization'] = 'Bearer ' . $credential->getBearerToken();
        } else {
            $suffix = $request->getSysEndpointSuffix();
            $suffix = $suffix === null ? $request->httpClient()->getSysEndpointSuffix() : $suffix;
            $headers['authorization'] = self::authorization($version, $credential->getAccessKeyId(),
                $credential->getAccessKeySecret(), str_replace('-', '', substr($headers['x-acs-date'], 0, 10)),
                self::region($headers['host'], $region, $suffix), $request->product, $signed, $canonical);
        }
        $options['query'] = $query;
        $request->uri = $request->uri->withQuery($queryString);
        $options['headers'] = $headers;
    }
}
