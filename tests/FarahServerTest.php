<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting;

use DOMDocument;
use Exception;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Constraint\IsEqual;
use PHPUnit\Framework\Constraint\IsFalse;
use PHPUnit\Framework\Constraint\StringContains;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Slothsoft\Core\DOMHelper;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\FarahUrl\FarahUrlAuthority;
use Slothsoft\FarahTesting\Exception\BrowserDriverNotFoundException;
use Symfony\Component\Panther\ProcessManager\ChromeManager;
use Symfony\Component\Panther\ProcessManager\FirefoxManager;
use Symfony\Component\Process\Process;

/**
 * FarahServerTest
 *
 * @see FarahServer
 *
 * @internal
 */
final class FarahServerTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(FarahServer::class), 'Failed to load class ' . FarahServer::class . '.');
    }
    
    private static int $reporting;
    
    public static function setUpBeforeClass(): void {
        TestUtils::changeWorkingDirectoryToComposerRoot();
        
        self::$reporting = error_reporting(E_ERROR | E_WARNING | E_PARSE);
    }
    
    public static function tearDownAfterClass(): void {
        error_reporting(self::$reporting);
    }
    
    /**
     * @throws \Exception
     */
    #[Test]
    #[RunInSeparateProcess]
    public function test_start_reportsMissingAutoloader(): void {
        $directory = getcwd();
        $this->assertNotFalse($directory);
        chdir(temp_dir(self::class));
        try {
            $sut = new FarahServer();
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Failed to resolve vendor/autoload.php');
            $sut->start();
        } finally {
            chdir($directory);
        }
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function test_start_reportsSocketCreationFailure(): void {
        require __DIR__ . '/../test-files/fail-socket-create.php';
        $sut = new FarahServer();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to create a listening socket');
        $sut->start();
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function test_start_reportsSocketNameFailure(): void {
        require __DIR__ . '/../test-files/fail-socket-name.php';
        $sut = new FarahServer();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Failed to determine a free port');
        $sut->start();
    }
    
    #[Test]
    public function test_start(): void {
        $sut = new FarahServer();
        $sut->start();
        
        $actual = file_get_contents($sut->uri . '/slothsoft@farah/phpinfo');
        
        $this->assertThat($actual, new StringContains(PHP_VERSION));
    }
    
    #[Test]
    public function test_start_throwsWhenCalledTwice(): void {
        $sut = new FarahServer();
        $sut->start();
        
        $this->expectException(LogicException::class);
        
        $sut->start();
    }
    
    #[Test]
    public function test_createClient_throwsWhenServerHasNotStarted(): void {
        $sut = new FarahServer();
        
        $this->expectException(LogicException::class);
        
        $sut->createClient();
    }
    
    #[Test]
    public function test_setModule_isUsedByServer(): void {
        $sut = new FarahServer();
        $assetsDirectory = realpath('test-files/module');
        $this->assertNotFalse($assetsDirectory);
        $sut->setModule(FarahUrlAuthority::createFromVendorAndModule('slothsoft-testing', 'test'), $assetsDirectory);
        $sut->start();
        
        $actual = file_get_contents($sut->uri . '/slothsoft-testing@test/php-info');
        
        $this->assertThat($actual, new StringContains(PHP_VERSION));
    }
    
    #[Test]
    public function test_setSitemap_isUsedByServer(): void {
        $sut = new FarahServer();
        $sut->setSitemap(FarahUrl::createFromReference('farah://slothsoft@farah/example-domain'));
        $sut->start();
        
        $actual = DOMHelper::loadDocument($sut->uri . '/sitemap');
        
        $this->assertNotNull($actual->documentElement);
        $this->assertThat($actual->documentElement->namespaceURI, new IsEqual(DOMHelper::NS_SITEMAP));
    }
    
    #[Test]
    public function test_createClient_andReturn(): void {
        $sut = new FarahServer();
        $sut->start();
        
        try {
            $client = $sut->createClient();
            $client->request('GET', '/slothsoft@farah/phpinfo');
            $sut->returnClientQuietly($client);
            $actual = $client->ping();
            
            $this->assertThat($actual, new IsFalse());
        } catch (BrowserDriverNotFoundException $e) {
            $this->markTestSkipped();
        }
    }
    
    #[Test]
    public function test_createClient_requestFromServer(): void {
        $sut = new FarahServer();
        $sut->start();
        
        try {
            $source = file_get_contents("$sut->uri/slothsoft@farah/phpinfo");
            
            $this->assertNotFalse($source);
            $document = new DOMDocument();
            $actual = $document->loadXML($source);
            $this->assertTrue($actual, "Failed to retrieve /slothsoft@farah/phpinfo:" . PHP_EOL . $source);
            
            $xpath = DOMHelper::loadXPath($document);
            $actual = $xpath->evaluate('string(//html:title)');
            $this->assertThat($actual, new IsEqual(sprintf('PHP %s - phpinfo()', PHP_VERSION)), "Failed to retrieve <title> from /slothsoft@farah/phpinfo:" . PHP_EOL . $source);
        } catch (BrowserDriverNotFoundException $e) {
            $this->markTestSkipped();
        }
    }
    
    #[Test]
    public function test_createClient_requestFromClient(): void {
        $sut = new FarahServer();
        $sut->start();
        
        try {
            $client = $sut->createClient();
            $client->request('GET', '/slothsoft@farah/phpinfo');
            $source = $client->getPageSource();
            $sut->returnClientQuietly($client);
            $document = new DOMDocument();
            $actual = $document->loadXML($source);
            $this->assertTrue($actual, "Failed to retrieve /slothsoft@farah/phpinfo:" . PHP_EOL . $source);
            
            $xpath = DOMHelper::loadXPath($document);
            $actual = $xpath->evaluate('string(//html:title)');
            $this->assertThat($actual, new IsEqual(sprintf('PHP %s - phpinfo()', PHP_VERSION)), "Failed to retrieve <title> from /slothsoft@farah/phpinfo:" . PHP_EOL . $source);
        } catch (BrowserDriverNotFoundException $e) {
            $this->markTestSkipped();
        }
    }
    
    #[Test]
    public function test_createClient_executeScript(): void {
        $sut = new FarahServer();
        $sut->start();
        
        try {
            $client = $sut->createClient();
            $client->request('GET', '/slothsoft@farah/phpinfo');
            $source = $client->getPageSource();
            
            $actual = $client->executeScript(<<<EOT
console.log(document.documentElement);
const node = document.querySelector("title");
if (!node) {
    return "ERROR: no title node. HTML:\\n" + document.documentElement;
}
return node.innerHTML;
EOT
            );
            $sut->returnClientQuietly($client);
            
            $this->assertThat($actual, new IsEqual(sprintf('PHP %s - phpinfo()', PHP_VERSION)), "Failed to retrieve <title> from /slothsoft@farah/phpinfo:" . PHP_EOL . $source);
        } catch (BrowserDriverNotFoundException $e) {
            $this->markTestSkipped();
        }
    }
    
    /**
     * @param class-string $managerClass
     * @throws Exception
     */
    #[Test]
    #[DataProvider('browserProvider')]
    #[RunInSeparateProcess]
    public function test_reusesDataDirectoryDriverAfterCacheDirectoryChanges(string $driver, string $cachedDriver, string $managerClass): void {
        ServerEnvironment::setDataDirectory(temp_dir(self::class));
        $dataDirectory = ServerEnvironment::getDataDirectory();
        $driversDirectory = $dataDirectory . DIRECTORY_SEPARATOR . 'farah-testing' . DIRECTORY_SEPARATOR . 'bdi-drivers';
        mkdir($driversDirectory, 0777, true);
        $suffix = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        $driverFile = $driversDirectory . DIRECTORY_SEPARATOR . $driver . $suffix;
        file_put_contents($driverFile, '');
        
        for ($i = 0; $i < 2; $i++) {
            $cacheDirectory = temp_dir(self::class);
            mkdir($cacheDirectory . DIRECTORY_SEPARATOR . 'bdi-drivers');
            file_put_contents($cacheDirectory . DIRECTORY_SEPARATOR . 'bdi-drivers' . DIRECTORY_SEPARATOR . $cachedDriver . $suffix, '');
            ServerEnvironment::setCacheDirectory($cacheDirectory);
            
            $server = new FarahServer();
            $server->start();
            try {
                // Panther is lazy: inspect the selected executable without starting a browser or invoking BDI.
                $client = $server->createClient();
                $manager = $client->getBrowserManager();
                self::assertInstanceOf($managerClass, $manager);
                $process = (new ReflectionProperty($manager, 'process'))->getValue($manager);
                self::assertInstanceOf(Process::class, $process);
                self::assertStringContainsString($driverFile, $process->getCommandLine());
                $server->returnClientQuietly($client);
            } finally {
                $server->quit();
            }
        }
    }
    
    /** @return iterable<string, array{string, string, class-string}> */
    public static function browserProvider(): iterable {
        yield 'Firefox' => ['geckodriver', 'chromedriver', FirefoxManager::class];
        yield 'Chrome' => ['chromedriver', 'geckodriver', ChromeManager::class];
    }
}
