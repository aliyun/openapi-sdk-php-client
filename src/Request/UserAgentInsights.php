<?php

namespace AlibabaCloud\Client\Request;

use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Credentials\AccessKeyCredential;
use AlibabaCloud\Client\Credentials\BearerTokenCredential;
use AlibabaCloud\Client\Credentials\EcsRamRoleCredential;
use AlibabaCloud\Client\Credentials\RamRoleArnCredential;
use AlibabaCloud\Client\Credentials\RsaKeyPairCredential;
use AlibabaCloud\Client\Credentials\StsCredential;

/** @internal */
final class UserAgentInsights
{
    private static $rules = [
        'CURSOR_AGENT' => 'c',
        'CLAUDECODE' => 'b',
        'CLAUDE_CODE' => 'b',
        'GEMINI_CLI' => 'j',
        'AUGMENT_AGENT' => 'a',
        'OPENCODE' => 'o',
        'OPENCODE_CLIENT' => 'o',
        'CLINE_ACTIVE' => 'l',
        'CODEX_SHELL' => 'd',
        'CODEX_SANDBOX' => 'd',
        'PI_CODING_AGENT' => 'p',
        'KIRO_SESSION_ID' => 'v',
        'ANTIGRAVITY_AGENT' => 'e',
        'AMP_CURRENT_THREAD_ID' => 'f',
        'COPILOT_CLI' => 'x',
        'QWENWORK_BASE_URL' => 'y',
        'QODERWORK_EXECUTION_ENV' => 'y',
        'QODERCN_CLI' => 'r',
        'QODER_AGENT' => 'q',
        'QODER_CLI' => 'r',
        'QWENPAW_LOG_LEVEL' => 's',
        'WORKBUDDY_APP_NAME' => 'w',
        'TRAE_BRAND_NAME' => 't',
        'HERMES_AGENT' => 'k',
        'DSH_SHELL' => 'h',
        'MAVIS_SESSION_TRANSFER_CLIENT' => 'i',
        'KIMI_AGENT_CLIENT_ID' => 'm',
        'ZCODE_APP_VERSION' => 'z',
        'ALIBABA_CLOUD_OPEN_AGENT' => 'n',
    ];

    private static function agents()
    {
        static $agents;
        if ($agents === null) {
            $codes = [];
            foreach (self::$rules as $key => $code) {
                if (preg_match('/\S/u', (string)getenv($key))) {
                    $codes[$code] = true;
                }
            }
            ksort($codes);
            $fallback = preg_match('/\S/u', (string)getenv('AGENT')) ? 'g' : 'u';
            $agents = $codes ? implode(',', array_keys($codes)) : $fallback;
        }
        return $agents;
    }

    public static function path($client, $credential)
    {
        if (!$credential) {
            return 'u';
        }
        $source = $client->sdkCredentialSource();
        $input = $client->getCredential();
        if ($input instanceof EcsRamRoleCredential) {
            return 'i,f,t';
        }
        if ($input instanceof RamRoleArnCredential && $credential instanceof StsCredential) {
            return $source . ',a,r,t';
        }
        if ($input instanceof RsaKeyPairCredential) {
            return $credential === $input ? 'k' : 'k,q,y';
        }
        if ($credential instanceof BearerTokenCredential) {
            return $source . ',b';
        }
        if ($credential instanceof StsCredential) {
            return $source . ',t';
        }
        return $credential instanceof AccessKeyCredential ? $source . ',a' : 'u,g,a';
    }

    private static function valid($value)
    {
        return is_string($value) && preg_match('/^[^\p{Cc}]*$/uD', $value);
    }

    private static function product($request)
    {
        $type = get_class($request);
        if ($type === RpcRequest::class || $type === RoaRequest::class) {
            return ';pv=n';
        }
        do {
            if (preg_match('/^AlibabaCloud\\\\(\w+)\\\\V[0-9]{8}\\\\/', $type, $matches)) {
                $metadata = 'AlibabaCloud\\' . $matches[1] . '\\SdkProductVersion';
                try {
                    $value = is_callable([$metadata, 'get']) ? $metadata::get() : null;
                } catch (\Exception $e) {
                    return ';pv=u';
                } catch (\Throwable $e) {
                    return ';pv=u';
                }
                if (!self::valid($value) || $value === '' || $value === 'n' || strlen($value) > 128) {
                    return ';pv=u';
                }
                return ';pv=' . strtr(rawurlencode($value), ['%3A' => ':', '%2F' => '/', '%2B' => '+', '%40' => '@']);
            }
        } while ($type = get_parent_class($type));
        return '';
    }

    public static function format($request, $async, $path, $endpoint, array $configs, array $raw)
    {
        $header = 'AlibabaCloud (' . PHP_OS . ' ' . php_uname('r') . '; ' . php_uname('m') .
            ') Client/' . AlibabaCloud::VERSION . ' PHP/' . PHP_VERSION .
            ' acua/1.0.0 (l=PHP/' . PHP_VERSION . ';d=openapi-core@' . AlibabaCloud::VERSION .
            ';sg=1;a=' . self::agents() . ';ac=' . $async . ';cp=' . $path . ';ep=' . $endpoint .
            self::product($request) . ')';
        $custom = [];
        foreach ($configs as $config) {
            foreach ($config as $name => $value) {
                if (self::valid($name) && ($value === null || self::valid($value))) {
                    $custom[$name] = $value === null ? $name : $name . '/' . $value;
                }
            }
        }
        foreach ($raw as $value) {
            if (self::valid($value) && $value !== '') {
                $custom[] = $value;
            }
        }
        if ($custom) {
            $header .= ' acuc/0.1 (' . preg_replace_callback('/[^\x20-\x7e]|[%()\\\\]/', static function ($match) {
                return rawurlencode($match[0]);
            }, implode(' ', $custom)) . ')';
        }
        return $header;
    }
}
