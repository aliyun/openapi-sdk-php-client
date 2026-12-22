<?php

namespace AlibabaCloud\Client\Result;

use Countable;
use Exception;
use ArrayAccess;
use IteratorAggregate;
use InvalidArgumentException;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use AlibabaCloud\Client\Request\Request;
use AlibabaCloud\Client\Traits\HasDataTrait;

/**
 * Result from Alibaba Cloud
 *
 * @property string|null RequestId
 *
 * @package   AlibabaCloud\Client\Result
 */
class Result extends Response implements ArrayAccess, IteratorAggregate, Countable
{
    use HasDataTrait;

    /**
     * Instance of the request.
     *
     * @var Request
     */
    protected $request;

    /**
     * @var UriInterface|null
     */
    private $requestUri;

    /**
     * Result constructor.
     *
     * @param ResponseInterface $response
     * @param Request           $request
     * @param string|null       $format     Response format selected for this send.
     * @param UriInterface|null $requestUri URI captured by the HTTP middleware.
     */
    public function __construct(
        ResponseInterface $response,
        Request $request = null,
        $format = null,
        UriInterface $requestUri = null
    ) {
        parent::__construct(
            $response->getStatusCode(),
            $response->getHeaders(),
            $response->getBody(),
            $response->getProtocolVersion(),
            $response->getReasonPhrase()
        );

        $this->request = $request;
        $this->requestUri = $requestUri === null && $request !== null ? $request->uri : $requestUri;
        if ($format === null) {
            $format = $request === null ? 'JSON' : $request->format;
        }

        $this->resolveData($format);
    }

    private function resolveData($format)
    {
        $content = $this->getBody()->getContents();

        switch (\strtoupper((string)$format)) {
            case 'JSON':
                $result_data = $this->jsonToArray($content);
                break;
            case 'XML':
                $result_data = $this->xmlToArray($content);
                break;
            case 'RAW':
                $result_data = $this->jsonToArray($content);
                break;
            default:
                $result_data = $this->jsonToArray($content);
        }

        if (!$result_data) {
            $result_data = [];
        }

        $this->dot($result_data);
    }

    /**
     * @param string $response
     *
     * @return array
     */
    private function jsonToArray($response)
    {
        try {
            return \GuzzleHttp\json_decode($response, true);
        } catch (InvalidArgumentException $exception) {
            return [];
        }
    }

    /**
     * @param string $string
     *
     * @return array
     */
    private function xmlToArray($string)
    {
        try {
            return json_decode(json_encode(simplexml_load_string($string)), true);
        } catch (Exception $exception) {
            return [];
        }
    }

    /**
     * @return string
     */
    public function __toString()
    {
        return (string)$this->getBody();
    }

    /**
     * @return Request
     */
    public function getRequest()
    {
        return $this->request;
    }

    /**
     * The URI sent for this response, even if the request object is reused.
     *
     * @return UriInterface|null
     */
    public function getRequestUri()
    {
        return $this->requestUri;
    }

    /**
     * @codeCoverageIgnore
     * @return Response
     * @deprecated
     */
    public function getResponse()
    {
        return $this;
    }

    /**
     * @return bool
     */
    public function isSuccess()
    {
        return 200 <= $this->getStatusCode()
               && 300 > $this->getStatusCode();
    }
}
