# Optional signature V3 and V4

Existing clients keep `v1`, the existing RPC/ROA signing protocol and their existing `SignatureInterface` instance.

```php
// On an existing client registered with AlibabaCloud:
$client->setSysSignatureVersion('v4'); // or 'v3'

$request = AlibabaCloud::rpc()
    ->product('Ecs') // preserve the original product-code case
    ->version('2014-05-26')
    ->action('DescribeRegions')
    ->host('ecs.cn-hangzhou.aliyuncs.com')
    ->scheme('https');
$request->setSysSignatureVersion('v3'); // optional per-request override

$client->setSysEndpointSuffix('example.test');
// $request->setSysEndpointSuffix('example.test') overrides the client setting.
```

Both clients and requests expose the system endpoint suffix through `setSysEndpointSuffix()` and `getSysEndpointSuffix()`. The request setting takes precedence over the client setting. The existing request `endpointSuffix()` option is an endpoint-routing rule and retains its original meaning.

Clients and requests use `setSysSignatureVersion()` and `getSysSignatureVersion()` for signing configuration. A request setting takes precedence over the client setting. Product request methods such as `withSignatureVersion()` and `getSignatureVersion()` access API parameters.

`json`, `form_params`, raw `body` and multipart options are serialized before signing, including options inherited from the client. The resulting bytes, content type and Content-MD5 are passed to Guzzle unchanged. This does not change the old protocol's existing POST parameter placement. No extra signing algorithm parameter or SHA1 fallback is introduced.

Both versions use HMAC-SHA256. V4 derives a signing key for the UTC date, signing region and **case-sensitive product code**. Explicitly selecting a version does not enable automatic fallback. The existing default RPC/ROA protocol and existing legacy signer configuration remain unchanged.

V4 uses the configured region when present. Otherwise it uses the system endpoint suffix to infer the region from the endpoint, with `center` as the fallback when there is no regional component. Unset or blank suffix settings fall back to `ALIBABA_CLOUD_ENDPOINT_SUFFIX`, then `aliyuncs.com` (the public `aliyuncs.alibaba` suffix is also recognized). Use the suffix appropriate for your environment.

RPC and ROA requests sign the exact serialized payload. Query parameters stay in the query and body parameters stay in the body. For raw JSON or binary content, set the content type and body before sending. STS credentials continue to use the existing credential provider; temporary credentials are carried in signed headers for V3/V4.

The tests include independent canonical-request and Authorization vectors verified against the Java V1 implementation, special-character query ordering, UTF-8 and binary payloads, legacy defaults and credential handling. Test domains and credentials are fictional.
