<?php

namespace Yotpo\Loyalty\Test\Unit\Helper;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Helper\Context;
use PHPUnit\Framework\TestCase;
use Yotpo\Loyalty\Helper\ApiRequest;
use Yotpo\Loyalty\Helper\Data;
use Yotpo\Loyalty\Lib\Http\Client\Curl;

/**
 * Outgoing Swell requests carry store and customer data, so they are logged only in debug mode.
 */
class ApiRequestTest extends TestCase
{
    public function testRequestAndResponseAreLoggedAtDebugLevel(): void
    {
        $levels = [];
        $yotpoHelper = $this->createMock(Data::class);
        $recordLevel = function ($message, $type = 'debug') use (&$levels, $yotpoHelper) {
            $levels[$message] = $type;
            return $yotpoHelper;
        };
        $yotpoHelper->method('log')->willReturnCallback($recordLevel);
        $curl = $this->createMock(Curl::class);
        $curl->method('getBody')->willReturn('{"status":"ok"}');

        $apiRequest = new ApiRequest(
            $this->createMock(Context::class),
            $yotpoHelper,
            $curl,
            $this->createMock(TypeListInterface::class)
        );
        $apiRequest->webhooksRequest(['api_key' => 'secret', 'topic' => 'orders/updated']);

        $this->assertSame('debug', $levels['[Yotpo - AbstractApi::sendSwellRequest() - request]']);
        $this->assertSame('debug', $levels['[Yotpo - AbstractApi::sendSwellRequest() - response]']);
    }
}
