<?php

namespace Yotpo\Loyalty\Test\Unit\Helper;

use Magento\Framework\Webapi\Rest\Request;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Yotpo\Loyalty\Helper\Data;

/**
 * Store view lookup by Swell API key (the shared secret check of the Swell REST API).
 */
class DataTest extends TestCase
{
    /**
     * Store views: id => [website id, module enabled, configured key (null = none saved, "" = cannot be decrypted)].
     */
    private const STORES = [
        1 => [1, true, 'key-A'],
        2 => [1, true, null],
        3 => [2, false, 'key-C'],
        4 => [2, true, ''],
    ];

    /**
     * @var mixed value of the shared_secret request param
     */
    private $sharedSecret;

    /**
     * @var string|false value of the X-Yotpo-Shared-Secret header, false when it is not sent
     */
    private $sharedSecretHeader = false;

    /**
     * @var Data
     */
    private $helper;

    protected function setUp(): void
    {
        $stores = [];
        foreach (self::STORES as $id => $store) {
            $stores[$id] = $this->createConfiguredMock(Store::class, ['getId' => $id, 'getWebsiteId' => $store[0]]);
        }
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        $request = $this->createMock(Request::class);
        $request->method('getParam')->willReturnCallback(function ($name) {
            return $name === 'shared_secret' ? $this->sharedSecret : null;
        });
        $request->method('getHeader')->willReturnCallback(function ($name) {
            return $name === 'X-Yotpo-Shared-Secret' ? $this->sharedSecretHeader : false;
        });

        $this->helper = $this->getMockBuilder(Data::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getRequest', 'getStoreManager', 'isEnabled', 'getSwellApiKey'])
            ->getMock();
        $this->helper->method('getRequest')->willReturn($request);
        $this->helper->method('getStoreManager')->willReturn($storeManager);
        $this->helper->method('isEnabled')->willReturnCallback(function ($scope, $storeId) {
            return self::STORES[$storeId][1];
        });
        $this->helper->method('getSwellApiKey')->willReturnCallback(function ($scope, $storeId) {
            return self::STORES[$storeId][2];
        });
    }

    /**
     * Same call as AbstractSwell::isAuthorized(): the request value is passed in as the key.
     *
     * @dataProvider sharedSecretProvider
     * @param mixed $sharedSecret
     * @param int|false $expectedStoreId
     */
    public function testGetStoreIdBySwellApiKey($sharedSecret, $expectedStoreId): void
    {
        $this->sharedSecret = $sharedSecret;
        $this->assertSame($expectedStoreId, $this->withWarningsAsErrors(function () use ($sharedSecret) {
            return $this->helper->getStoreIdBySwellApiKey($sharedSecret);
        }));
    }

    /**
     * @return array
     */
    public static function sharedSecretProvider(): array
    {
        return [
            'missing secret, store view without a key' => [null, false],
            'empty secret, store view key cannot be decrypted' => ['', false],
            'wrong secret' => ['wrong', false],
            'array secret' => [['x'], false],
            'key of a store view with the module disabled' => ['key-C', false],
            'valid key' => ['key-A', 1],
        ];
    }

    /**
     * Same lookup as AbstractSwell::isAuthorized(), with the secret sent as a header, a param or both.
     *
     * @dataProvider headerAndParamProvider
     * @param string|false $header
     * @param mixed $param
     * @param int|false $expectedStoreId
     */
    public function testHeaderIsReadBeforeParam($header, $param, $expectedStoreId): void
    {
        $this->sharedSecretHeader = $header;
        $this->sharedSecret = $param;
        $this->assertSame($expectedStoreId, $this->withWarningsAsErrors(function () {
            return $this->helper->getStoreIdBySwellApiKey($this->helper->getSwellSharedSecret());
        }));
        $this->assertSame($expectedStoreId === false ? [] : [$expectedStoreId], $this->helper->getStoreIdsBySwellApiKey());
    }

    /**
     * @return array
     */
    public static function headerAndParamProvider(): array
    {
        return [
            'valid header, no param' => ['key-A', null, 1],
            'valid header, wrong param' => ['key-A', 'wrong', 1],
            'wrong header, valid param' => ['wrong', 'key-A', false],
            'empty header falls back to valid param' => ['', 'key-A', 1],
            'no header, valid param' => [false, 'key-A', 1],
            'no header, no param' => [false, null, false],
            'empty header, empty param' => ['', '', false],
            'empty header, array param' => ['', ['key-A'], false],
            'key of a store view with the module disabled' => ['key-C', null, false],
            'header of a store view whose key cannot be decrypted' => ['', null, false],
        ];
    }

    public function testStoreIdsFallBackToRequestParam(): void
    {
        $this->sharedSecret = null;
        $this->assertSame([], $this->helper->getStoreIdsBySwellApiKey());

        $this->sharedSecret = 'key-A';
        $this->assertSame([1], $this->helper->getStoreIdsBySwellApiKey());
    }

    public function testWebsiteIds(): void
    {
        $this->sharedSecret = null;
        $this->assertSame([], $this->helper->getWebsiteIdsBySwellApiKey());

        $this->sharedSecret = 'key-A';
        $this->assertSame([1], $this->helper->getWebsiteIdsBySwellApiKey());

        $this->sharedSecret = null;
        $this->sharedSecretHeader = 'key-A';
        $this->assertSame([1], $this->helper->getWebsiteIdsBySwellApiKey());
    }

    /**
     * Runs the callback and fails on any PHP warning or notice it raises.
     *
     * @param callable $callback
     * @return mixed
     */
    private function withWarningsAsErrors(callable $callback)
    {
        set_error_handler(function ($severity, $message) {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }
}
