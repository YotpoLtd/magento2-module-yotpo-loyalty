<?php

namespace Yotpo\Loyalty\Test\Unit\Helper;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yotpo\Loyalty\Helper\Data;
use Yotpo\Loyalty\Model\Logger as YotpoLogger;

/**
 * Secrets never reach the log files written by Data::log().
 */
class DataLogTest extends TestCase
{
    /**
     * @var array context arrays passed to any logger
     */
    private $logged = [];

    /**
     * @var Data
     */
    private $helper;

    protected function setUp(): void
    {
        $capture = function ($message, array $context = []) {
            $this->logged[] = $context;
        };
        $logger = $this->createMock(LoggerInterface::class);
        $yotpoLogger = $this->createMock(YotpoLogger::class);
        foreach (['info', 'error', 'debug'] as $level) {
            $logger->method($level)->willReturnCallback($capture);
            $yotpoLogger->method($level)->willReturnCallback($capture);
        }

        $this->helper = $this->getMockBuilder(Data::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isDebugMode'])
            ->getMock();
        $this->helper->method('isDebugMode')->willReturn(true);

        foreach (['_logger' => $logger, '_yotpoLogger' => $yotpoLogger] as $property => $value) {
            $reflection = new \ReflectionProperty(Data::class, $property);
            $reflection->setAccessible(true);
            $reflection->setValue($this->helper, $value);
        }
    }

    /**
     * @dataProvider levelProvider
     * @param string $level
     */
    public function testSecretsAreMaskedAtEveryLevel(string $level): void
    {
        $schema = new \stdClass();
        $schema->api_key = 'secret-1';
        $schema->customer = ['email' => 'a@example.com'];

        $this->helper->log('request', $level, [
            'params' => ['api_key' => 'secret-2', 'guid' => 'g-1', 'nested' => ['API_KEY' => 'secret-3']],
            'schema' => $schema,
            'shared_secret' => 'secret-4',
        ]);

        $this->assertCount(2, $this->logged);
        foreach ($this->logged as $context) {
            $dump = json_encode($context);
            $this->assertStringNotContainsString('secret-', $dump);
            $this->assertSame('g-1', $context['params']['guid']);
            $this->assertSame('a@example.com', $context['schema']->customer['email']);
        }
    }

    /**
     * @return array
     */
    public static function levelProvider(): array
    {
        return [['info'], ['error'], ['debug']];
    }

    public function testCallerDataIsNotChanged(): void
    {
        $schema = new \stdClass();
        $schema->api_key = 'secret-1';
        $params = ['api_key' => 'secret-2', 'schema' => $schema];

        $this->helper->log('request', 'info', $params);

        $this->assertSame('secret-2', $params['api_key']);
        $this->assertSame('secret-1', $schema->api_key);
    }
}
