<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Test\Unit;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\DeploymentConfig\Reader;
use Magento\Framework\Config\ConfigOptionsListConstants;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\RuntimeException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeploymentConfigTest extends TestCase
{
    /**
     * @var array
     */
    private static $fixture
        = [
            'configData1' => 'scalar_value',
            'configData2' => [
                'foo' => 1,
                'bar' => ['baz' => 2],
            ],
            'configData3' => null,
            'test_override' => 'original',
        ];

    /**
     * @var array
     */
    private static $flattenedFixture
        = [
            'configData1' => 'scalar_value',
            'configData2' => [
                'foo' => 1,
                'bar' => ['baz' => 2],
            ],
            'configData2/foo' => 1,
            'configData2/bar' => ['baz' => 2],
            'configData2/bar/baz' => 2,
            'configData3' => null,
            'test_override' => 'overridden',
        ];

    /**
     * @var array
     */
    private static $flattenedFixtureSecond
        = [
            'test_override' => 'overridden2'
        ];

    /**
     * @var array
     */
    protected static $fixtureConfig;

    /**
     * @var array
     */
    protected static $fixtureConfigMerged;

    /**
     * @var DeploymentConfig
     */
    protected $deploymentConfig;

    /**
     * @var DeploymentConfig
     */
    protected $_deploymentConfigMerged;

    /**
     * @var MockObject
     */
    private $readerMock;

    public static function setUpBeforeClass(): void
    {
        self::$fixtureConfig = require __DIR__ . '/_files/config.php';
        self::$fixtureConfigMerged = require __DIR__ . '/_files/other/local_developer_merged.php';
    }

    protected function setUp(): void
    {
        $this->readerMock = $this->createMock(Reader::class);
        $this->deploymentConfig = new DeploymentConfig(
            $this->readerMock,
            ['test_override' => 'overridden']
        );
        $this->_deploymentConfigMerged = new DeploymentConfig(
            $this->readerMock,
            require __DIR__ . '/_files/other/local_developer.php'
        );
    }

    /**
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function testGetters(): void
    {
        $this->readerMock->expects($this->any())->method('load')->willReturn(self::$fixture);
        $this->assertSame(self::$flattenedFixture, $this->deploymentConfig->get());
        $this->assertSame('scalar_value', $this->deploymentConfig->getConfigData('configData1'));
        $this->assertSame(self::$fixture['configData2'], $this->deploymentConfig->getConfigData('configData2'));
        $this->assertSame(self::$fixture['configData3'], $this->deploymentConfig->getConfigData('configData3'));
        $this->assertSame('', $this->deploymentConfig->get('configData3'));
        $this->assertSame('defaultValue', $this->deploymentConfig->get('invalid_key', 'defaultValue'));
        $this->assertNull($this->deploymentConfig->getConfigData('invalid_key'));
        $this->assertSame('overridden', $this->deploymentConfig->get('test_override'));
    }

    /**
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function testGettersReloadConfig(): void
    {
        $this->readerMock->expects($this->any())->method('load')->willReturn(self::$flattenedFixtureSecond);
        $this->deploymentConfig = new DeploymentConfig(
            $this->readerMock,
            ['test_override' => 'overridden2']
        );
        $this->assertNull($this->deploymentConfig->get('invalid_key'));
        $this->assertNull($this->deploymentConfig->getConfigData('invalid_key'));
        putenv('MAGENTO_DC_A=abc');
        $this->assertSame('abc', $this->deploymentConfig->get('a'));
        $this->assertSame('overridden2', $this->deploymentConfig->get('test_override'));
    }

    /**
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function testIsAvailable(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn(
            [
                ConfigOptionsListConstants::CONFIG_PATH_INSTALL_DATE => 1,
            ]
        );
        $object = new DeploymentConfig($this->readerMock);
        $this->assertTrue($object->isAvailable());
    }

    /**
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function testNotAvailable(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn([]);
        $object = new DeploymentConfig($this->readerMock);
        $this->assertFalse($object->isAvailable());
    }

    /**
     * test if the configuration changes during the same request, the configuration remain the same
     *
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function testNotAvailableThenAvailable(): void
    {
        $this->readerMock->expects($this->exactly(1))->method('load')->willReturn(['Test']);
        $object = new DeploymentConfig($this->readerMock);
        $this->assertFalse($object->isAvailable());
        $this->assertFalse($object->isAvailable());
    }

    /**
     * @param array $data
     * @throws FileSystemException
     * @throws RuntimeException
     */
    #[DataProvider('keyCollisionDataProvider')]
    public function testKeyCollision(array $data): void
    {
        $this->expectException('Exception');
        $this->expectExceptionMessage('Key collision');
        $this->readerMock->expects($this->once())->method('load')->willReturn($data);
        $object = new DeploymentConfig($this->readerMock);
        $object->get();
    }

    protected function tearDown(): void
    {
        foreach (array_keys(getenv()) as $key) {
            if (false !== \strpos($key, 'MAGENTO_DC')) {
                putenv($key);
            }
        }
        parent::tearDown();
    }

    /**
     * @return array
     */
    public static function keyCollisionDataProvider(): array
    {
        return [
            [['foo' => ['bar' => '1'], 'foo/bar' => '2']],
            [['foo/bar' => '1', 'foo' => ['bar' => '2']]],
            [['foo' => ['subfoo' => ['subbar' => '1'], 'subfoo/subbar' => '2'], 'bar' => '3']],
        ];
    }

    /**
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function testResetData(): void
    {
        $this->readerMock->expects($this->exactly(2))->method('load')->willReturn(self::$fixture);
        $this->assertSame(self::$flattenedFixture, $this->deploymentConfig->get());
        $this->deploymentConfig->resetData();
        // second time to ensure loader will be invoked only once after reset
        $this->assertSame(self::$flattenedFixture, $this->deploymentConfig->get());
        $this->assertSame(self::$flattenedFixture, $this->deploymentConfig->get());
    }

    /**
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function testIsDbAvailable(): void
    {
        $this->readerMock->expects(self::once())->method('load')->willReturn([]);
        $this->assertFalse($this->deploymentConfig->isDbAvailable());
    }

    public function testGetLoadsConfigOnceWhenKeyIsMissing(): void
    {
        $this->readerMock->expects(self::once())->method('load')->willReturn(['a' => 'a']);
        putenv('MAGENTO_DC_B=b');
        self::assertNull($this->deploymentConfig->get('c/d'));
        self::assertNull($this->deploymentConfig->get('c/d'));
    }

    public function testGetConfigDataLoadsConfigOnceWhenKeyIsMissing(): void
    {
        $this->readerMock->expects(self::once())->method('load')->willReturn(['a' => 'a']);
        putenv('MAGENTO_DC_B=b');
        self::assertNull($this->deploymentConfig->getConfigData('c'));
        self::assertNull($this->deploymentConfig->getConfigData('c'));
    }

    public function testGetLoadsConfigOnceWhenConfigIsEmpty(): void
    {
        $this->readerMock->expects(self::once())->method('load')->willReturn([]);
        putenv('MAGENTO_DC_B=b');
        self::assertNull($this->deploymentConfig->get('c/d'));
        self::assertNull($this->deploymentConfig->get('c/d'));
    }

    public function testGetConfigDataLoadsConfigOnceWhenConfigIsEmpty(): void
    {
        $this->readerMock->expects(self::once())->method('load')->willReturn([]);
        putenv('MAGENTO_DC_B=b');
        self::assertNull($this->deploymentConfig->getConfigData('c'));
        self::assertNull($this->deploymentConfig->getConfigData('c'));
    }

    /**
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function testResetDataOnMissingConfig(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn(self::$fixture);
        $defaultValue = 'some_default_value';
        $result = $this->deploymentConfig->get('missing/key', $defaultValue);
        $this->assertEquals($defaultValue, $result);
    }

    public function testNoEnvVariables(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn(['a'=>'b']);
        $this->assertSame('b', $this->deploymentConfig->get('a'));
    }

    public function testEnvVariables(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn([]);
        putenv('MAGENTO_DC__OVERRIDE={"a": "c"}');
        $this->assertSame('c', $this->deploymentConfig->get('a'));
    }

    public function testEnvVariablesWithNoBaseConfig(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn(['a'=>'b']);
        putenv('MAGENTO_DC_A=c');
        putenv('MAGENTO_DC_B__B__B=D');
        putenv('MAGENTO_DC_C=false');
        $this->assertSame('c', $this->deploymentConfig->get('a'));
        $this->assertSame(['b' => ['b' => 'D']], $this->deploymentConfig->get('b'));
        $this->assertSame(['b' => 'D'], $this->deploymentConfig->get('b/b'));
        $this->assertSame('D', $this->deploymentConfig->get('b/b/b'));
        $this->assertFalse($this->deploymentConfig->get('c'));
    }

    public function testNestedEnvVariablesOverrideParentPathsInGet(): void
    {
        $fileConnectionConfig = [
            'host' => 'file-host',
            'dbname' => 'file-database',
            'username' => 'file-user',
            'password' => 'file-password',
            'active' => '0',
            'model' => 'file-model',
            'engine' => 'file-engine',
            'initStatements' => 'file-init-statements',
            'driver_options' => [
                1014 => true,
                1002 => 'preserved-driver-option',
            ],
            'file_only' => 'preserved-value',
        ];
        $this->readerMock->expects($this->once())->method('load')->willReturn(
            ['db' => ['connection' => ['default' => $fileConnectionConfig]]]
        );

        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__HOST=db');
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__DBNAME=magento');
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__USERNAME=magento');
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__PASSWORD=magento');
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__ACTIVE=1');
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__MODEL=mysql4');
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__ENGINE=innodb');
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__INITSTATEMENTS=SET NAMES utf8;');
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__DRIVER_OPTIONS__1014=false');

        $configDataConnection = $this->deploymentConfig->getConfigData('db')['connection']['default'];
        $connectionConfig = $this->deploymentConfig->get(ConfigOptionsListConstants::CONFIG_PATH_DB_CONNECTION_DEFAULT);

        $this->assertSame('db', $connectionConfig['host']);
        $this->assertSame('magento', $connectionConfig['dbname']);
        $this->assertSame('magento', $connectionConfig['username']);
        $this->assertSame('magento', $connectionConfig['password']);
        $this->assertSame('1', $connectionConfig['active']);
        $this->assertSame('mysql4', $connectionConfig['model']);
        $this->assertSame('innodb', $connectionConfig['engine']);
        $this->assertSame('SET NAMES utf8;', $connectionConfig['initStatements']);
        $this->assertArrayNotHasKey('initstatements', $connectionConfig);
        $this->assertSame(
            'SET NAMES utf8;',
            $this->deploymentConfig->get(
                ConfigOptionsListConstants::CONFIG_PATH_DB_CONNECTION_DEFAULT . '/initStatements'
            )
        );
        $this->assertFalse($connectionConfig['driver_options'][1014]);
        $this->assertSame('preserved-driver-option', $connectionConfig['driver_options'][1002]);
        $this->assertSame('preserved-value', $connectionConfig['file_only']);
        $this->assertSame(
            $connectionConfig,
            $this->deploymentConfig->get()['db/connection/default']
        );
        $this->assertSame(
            $fileConnectionConfig,
            $configDataConnection
        );
        $this->assertSame(
            'db',
            $this->deploymentConfig->get(ConfigOptionsListConstants::CONFIG_PATH_DB_CONNECTION_DEFAULT . '/host')
        );
        $this->assertFalse(
            $this->deploymentConfig->get(
                ConfigOptionsListConstants::CONFIG_PATH_DB_CONNECTION_DEFAULT_DRIVER_OPTIONS . '/1014'
            )
        );
    }

    public function testEnvVariablePrecedence(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn(['precedence' => 'file']);
        $deploymentConfig = new DeploymentConfig($this->readerMock, ['precedence' => 'constructor']);
        putenv('MAGENTO_DC__OVERRIDE={"precedence": "json"}');
        putenv('MAGENTO_DC_PRECEDENCE=environment');

        $this->assertSame('environment', $deploymentConfig->get('precedence'));
        $this->assertSame('json', $deploymentConfig->getConfigData('precedence'));
    }

    public function testNestedEnvVariablesAreReloadedAfterReset(): void
    {
        $this->readerMock->expects($this->exactly(2))->method('load')->willReturn([]);
        putenv('MAGENTO_DC_A__B=first');

        $this->assertSame(['b' => 'first'], $this->deploymentConfig->get('a'));
        putenv('MAGENTO_DC_A__B=second');
        $this->assertSame(['b' => 'first'], $this->deploymentConfig->get('a'));

        $this->deploymentConfig->resetData();
        $this->assertSame(['b' => 'second'], $this->deploymentConfig->get('a'));
    }

    public function testScalarParentEnvVariableKeepsExactPathValue(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn([]);
        putenv('MAGENTO_DC_A=parent');
        putenv('MAGENTO_DC_A__B=child');

        $this->assertSame('parent', $this->deploymentConfig->get('a'));
        $this->assertSame('child', $this->deploymentConfig->get('a/b'));
    }

    public function testConventionalEnvVariablesDoNotMakeDbAvailable(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn([]);
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__HOST=db');

        $this->assertFalse($this->deploymentConfig->isDbAvailable());
        $this->assertNull($this->deploymentConfig->getConfigData('db'));
        $this->assertSame(['host' => 'db'], $this->deploymentConfig->get('db/connection/default'));
    }

    public function testConventionalEnvVariablesDoNotChangeConfigData(): void
    {
        $fileCache = ['frontend' => ['default' => ['backend' => 'file-backend']]];
        $this->readerMock->expects($this->once())->method('load')->willReturn(['cache' => $fileCache]);
        putenv('MAGENTO_DC_CACHE__FRONTEND__DEFAULT__BACKEND=env-backend');

        $this->assertSame($fileCache, $this->deploymentConfig->getConfigData('cache'));
        $this->assertSame(['backend' => 'env-backend'], $this->deploymentConfig->get('cache/frontend/default'));
    }

    public function testMalformedEnvVariableNamesAreIgnored(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn(['db' => ['host' => 'file']]);
        putenv('MAGENTO_DC__DB=underscore');
        putenv('MAGENTO_DC___DB=leading-empty-segment');
        putenv('MAGENTO_DC_DB__=trailing-empty-segment');
        putenv('MAGENTO_DC_DB____HOST=middle-empty-segment');
        putenv('FOO_MAGENTO_DC_DB=embedded-prefix');
        putenv('MAGENTO_DC_DB__NAME=n');
        putenv('MAGENTO_DC_0__DB=zero');

        $this->assertSame(['host' => 'file', 'name' => 'n'], $this->deploymentConfig->get('db'));
        $this->assertSame('zero', $this->deploymentConfig->get('0/db'));
        $this->assertSame('underscore', $this->deploymentConfig->get('_db'));
        $flatData = $this->deploymentConfig->get();
        $this->assertArrayNotHasKey('/db', $flatData);
        $this->assertArrayNotHasKey('db/', $flatData);
        $this->assertArrayNotHasKey('db//host', $flatData);
        $this->assertArrayNotHasKey('foo_db', $flatData);
        $this->assertNull($this->deploymentConfig->get('foo_db'));
    }

    public function testScalarEnvVariableKeepsFileArrayDescendants(): void
    {
        $this->readerMock->expects($this->once())
            ->method('load')
            ->willReturn(['db' => ['connection' => ['default' => ['host' => 'file-host']]]]);
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT=scalar');

        $this->assertSame('scalar', $this->deploymentConfig->get('db/connection/default'));
        $this->assertSame('file-host', $this->deploymentConfig->get('db/connection/default/host'));
        $this->assertSame(['default' => ['host' => 'file-host']], $this->deploymentConfig->get('db/connection'));
    }

    public function testNestedEnvVariableKeepsFileScalarParent(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn(['a' => 'file']);
        putenv('MAGENTO_DC_A__B=child');

        $this->assertSame('file', $this->deploymentConfig->get('a'));
        $this->assertSame('child', $this->deploymentConfig->get('a/b'));
    }

    public function testNestedEnvVariableReplacesMixedCaseKey(): void
    {
        $fileModules = ['Magento_Catalog' => 1, 'Magento_Store' => 1];
        $this->readerMock->expects($this->once())->method('load')->willReturn(['modules' => $fileModules]);
        putenv('MAGENTO_DC_MODULES__MAGENTO_CATALOG=0');

        $this->assertSame(['Magento_Catalog' => '0', 'Magento_Store' => 1], $this->deploymentConfig->get('modules'));
        $this->assertSame('0', $this->deploymentConfig->get('modules/Magento_Catalog'));
        $this->assertSame('0', $this->deploymentConfig->get('modules/magento_catalog'));
        $this->assertSame($fileModules, $this->deploymentConfig->getConfigData('modules'));
    }

    public function testExactKeyMatchWinsOverCaseInsensitiveMatch(): void
    {
        $this->readerMock->expects($this->once())
            ->method('load')
            ->willReturn(['a' => ['Key' => 'upper', 'key' => 'lower']]);
        putenv('MAGENTO_DC_A__KEY=env');

        $this->assertSame(['Key' => 'upper', 'key' => 'env'], $this->deploymentConfig->get('a'));
    }

    public function testEnvOnlyInitStatementsUseAdapterKey(): void
    {
        $this->readerMock->expects($this->once())
            ->method('load')
            ->willReturn(['db' => ['connection' => ['default' => ['host' => 'file-host']]]]);
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__INITSTATEMENTS=SET NAMES utf8mb4;');

        $this->assertSame(
            ['host' => 'file-host', 'initStatements' => 'SET NAMES utf8mb4;'],
            $this->deploymentConfig->get('db/connection/default')
        );
    }

    public function testEnvOnlyDbConnectionUsesAdapterKeyWithoutFileDbSection(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn([]);
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__HOST=env-host');
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__INITSTATEMENTS=SET NAMES utf8mb4;');

        $this->assertSame(
            ['host' => 'env-host', 'initStatements' => 'SET NAMES utf8mb4;'],
            $this->deploymentConfig->get('db/connection/default')
        );
        $this->assertSame(
            'SET NAMES utf8mb4;',
            $this->deploymentConfig->get('db/connection/default/initStatements')
        );
        $this->assertNull($this->deploymentConfig->getConfigData('db'));
    }

    public function testExactInitStatementsKeyIsNotCanonicalized(): void
    {
        $this->readerMock->expects($this->once())
            ->method('load')
            ->willReturn(
                ['db' => ['connection' => ['default' => ['initstatements' => 'lower', 'initStatements' => 'upper']]]]
            );
        putenv('MAGENTO_DC_DB__CONNECTION__DEFAULT__INITSTATEMENTS=env');

        $this->assertSame(
            ['initstatements' => 'env', 'initStatements' => 'upper'],
            $this->deploymentConfig->get('db/connection/default')
        );
    }

    public function testEnvSlashKeyDoesNotCollideWithNestedEnvVariable(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn(['foo/bar' => 'file']);
        putenv('MAGENTO_DC_FOO__BAR=env');

        $this->assertSame('env', $this->deploymentConfig->get('foo/bar'));
        $this->assertSame(['bar' => 'env'], $this->deploymentConfig->get('foo'));
    }

    public function testConventionalEnvValuesAreNotSubstituted(): void
    {
        $this->readerMock->expects($this->once())->method('load')->willReturn([]);
        putenv('MAGENTO_DC_LITERAL_SOURCE=resolved');
        putenv('MAGENTO_DC_LIT__X=#env(MAGENTO_DC_LITERAL_SOURCE)');

        $this->assertSame(['x' => '#env(MAGENTO_DC_LITERAL_SOURCE)'], $this->deploymentConfig->get('lit'));
        $this->assertSame('#env(MAGENTO_DC_LITERAL_SOURCE)', $this->deploymentConfig->get('lit/x'));
    }

    public function testEnvVariablesSubstitution(): void
    {
        $this->readerMock->expects($this->once())
            ->method('load')
            ->willReturn(
                [
                    'a'=>'#env(MAGENTO_DC____A)',
                    'b'=>'#env(MAGENTO_DC____B, "test")',
                    'c'=>'#env(MAGENTO_DC____D, "e$%^&")'
                ]
            );
        putenv('MAGENTO_DC____A=c');
        putenv('MAGENTO_DC____B=D');
        $this->assertSame('c', $this->deploymentConfig->get('a'));
        $this->assertSame('D', $this->deploymentConfig->get('b'), 'return value from env');
        $this->assertSame('e$%^&', $this->deploymentConfig->get('c'), 'return default value');
    }

    /**
     * @return void
     * @throws FileSystemException
     * @throws RuntimeException
     */
    public function testShouldntReloadDataOnMissingConfig(): void
    {
        $this->readerMock->expects($this->once())
            ->method('load')
            ->willReturn(['db' => ['connection' => ['default' => ['host' => 'localhost']]]]);
        $connectionConfig1 = $this->deploymentConfig->get(
            ConfigOptionsListConstants::CONFIG_PATH_DB_CONNECTIONS . '/' . 'default'
        );
        $this->assertArrayHasKey('host', $connectionConfig1);
        $connectionConfig2 = $this->deploymentConfig->get(
            ConfigOptionsListConstants::CONFIG_PATH_DB_CONNECTIONS . '/' . 'default'
        );
        $this->assertArrayHasKey('host', $connectionConfig2);
        $result1 = $this->deploymentConfig->get('missing/key');
        $this->assertNull($result1);
        $result2 = $this->deploymentConfig->get('missing/key');
        $this->assertNull($result2);
        $result3 = $this->deploymentConfig->get('missing/key');
        $this->assertNull($result3);
    }

    /**
     * @return void
     */
    public function testShouldntLoadMultipleTimes() : void
    {
        $this->readerMock->expects($this->once())->method('load')
            ->willReturn(['a' => ['a' => ['a' => 1]]]);
        $this->deploymentConfig->get('a/a/a');
        $this->deploymentConfig->get('a/a/b');
        $this->deploymentConfig->get('a/a/c');
        $this->deploymentConfig->get('a/b/a');
        $this->deploymentConfig->get('a/b/b');
        $this->deploymentConfig->get('a/b/c');
    }

    /**
     * @return void
     */
    public function testShouldReloadPreviouslyUnsetKeysAfterReset() : void
    {
        $testValue = 42;
        $loadReturn = ['a' => ['a' => ['a' => 1]]];
        $this->readerMock->expects($this->any())->method('load')
            ->willReturnCallback(
                function () use (&$loadReturn) {
                    return $loadReturn;
                }
            );
        $this->deploymentConfig->get('a/a/a');
        $abcReturnValue1 = $this->deploymentConfig->get('a/b/c');
        $this->assertNull($abcReturnValue1); // first try, it isn't set yet.
        $loadReturn = ['a' => ['a' => ['a' => 1], 'b' => ['c' => $testValue]]];
        $this->deploymentConfig->resetData();
        $this->deploymentConfig->get('a/a/a');
        $abcReturnValue2 = $this->deploymentConfig->get('a/b/c');
        $this->assertEquals($testValue, $abcReturnValue2); // second try, it should load the newly set value
    }
}
