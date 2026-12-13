<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting;

use Facebook\WebDriver\Exception\PhpWebDriverExceptionInterface;
use LogicException;
use RuntimeException;
use Slothsoft\Core\CLI;
use Slothsoft\Core\FileSystem;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\Exception\FileNotFoundException;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\FarahUrl\FarahUrlAuthority;
use Slothsoft\FarahTesting\Exception\BrowserDriverNotFoundException;
use SplFileInfo;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\ProcessManager\WebServerManager;

/**
 * Runs a local Farah server and manages browser clients.
 */
class FarahServer {
    
    private static function findFreePort(): int {
        $addr = '';
        $port = 0;
        $sock = @socket_create_listen($port);
        if ($sock === false) {
            throw new RuntimeException('Failed to create a listening socket: ' . socket_strerror(socket_last_error()));
        }
        try {
            if (! @socket_getsockname($sock, $addr, $port) or $port === 0) {
                throw new RuntimeException('Failed to determine a free port: ' . socket_strerror(socket_last_error($sock)));
            }
        } finally {
            socket_close($sock);
        }
        
        return $port;
    }
    
    /**
     * @var array<string, string>
     */
    private array $env = [];
    
    private WebServerManager $manager;
    
    public string $uri;
    
    public function __construct() {
    }
    
    public function setModule(FarahUrlAuthority $module, string $assetsDirectory): void {
        if (! is_dir($assetsDirectory)) {
            throw new FileNotFoundException(new SplFileInfo($assetsDirectory));
        }
        
        $manifestDirectory = realpath($assetsDirectory);
        if ($manifestDirectory === false) {
            throw new FileNotFoundException(new SplFileInfo($assetsDirectory));
        }
        
        $this->env['FARAH_MODULE_VENDOR'] = $module->getVendor();
        $this->env['FARAH_MODULE_NAME'] = $module->getModule();
        $this->env['FARAH_MODULE_MANIFEST'] = $manifestDirectory;
    }
    
    public function setSitemap(FarahUrl $url): void {
        $this->env['FARAH_SITEMAP'] = (string) $url;
    }
    
    public function start(): void {
        if (isset($this->manager)) {
            throw new LogicException('FarahServer has already been started.');
        }
        
        $documentRoot = realpath(__DIR__ . '/../server');
        if ($documentRoot === false) {
            throw new RuntimeException('Failed to resolve the Farah server document root.');
        }
        $autoload = realpath('vendor/autoload.php');
        if ($autoload === false) {
            throw new RuntimeException('Failed to resolve vendor/autoload.php from the current working directory.');
        }
        $hostname = '127.0.0.1';
        $port = self::findFreePort();
        $router = '';
        $readinessPath = '';
        $this->env['FARAH_AUTOLOAD'] = $autoload;
        
        $this->uri = sprintf('http://%s:%d', $hostname, $port);
        
        $this->manager = new WebServerManager($documentRoot, $hostname, $port, $router, $readinessPath, $this->env);
        $this->manager->start();
    }
    
    public function __destruct() {
        $this->quit();
    }
    
    public function quit(): void {
        if (isset($this->manager)) {
            $this->manager->quit();
            unset($this->manager);
        }
    }
    
    /** @var list<string> */
    private static array $firefoxExecutables = [
        'geckodriver.exe',
        'geckodriver'
    ];
    
    /** @var list<string> */
    private static array $firefoxArguments = [
        '--headless',
        '--window-size=1200,1100',
        '--no-deelevate',
        '--new-instance'
    ];
    
    /** @var list<string> */
    private static array $chromeExecutables = [
        'chromedriver.exe',
        'chromedriver'
    ];
    
    /** @var list<string> */
    private static array $chromeArguments = [
        '--headless=new',
        '--window-size=1200,1100',
        '--disable-gpu',
        '--no-zygote',
        '--disable-dev-shm-usage',
        '--disable-background-networking',
        '--disable-extensions',
        '--no-first-run',
        '--no-default-browser-check',
        '--remote-allow-origins=*'
    ];
    
    public function createClient(): Client {
        if (! isset($this->manager)) {
            throw new LogicException('FarahServer must be started before creating clients.');
        }
        
        $driversDirectory = ServerEnvironment::getDataDirectory() . DIRECTORY_SEPARATOR . 'farah-testing' . DIRECTORY_SEPARATOR . 'bdi-drivers';
        
        $options = [];
        $options['port'] = self::findFreePort();
        $options['request_timeout_in_ms'] = 300_000;
        
        for ($i = 0; $i < 2; $i++) {
            foreach (self::$firefoxExecutables as $executable) {
                if (file_exists($driversFile = $driversDirectory . DIRECTORY_SEPARATOR . $executable)) {
                    return Client::createFirefoxClient($driversFile, self::$firefoxArguments, $options, $this->uri);
                }
            }
            
            foreach (self::$chromeExecutables as $executable) {
                if (file_exists($driversFile = $driversDirectory . DIRECTORY_SEPARATOR . $executable)) {
                    return Client::createChromeClient($driversFile, self::$chromeArguments, $options, $this->uri);
                }
            }
            
            if (! $this->detectDrivers($driversDirectory)) {
                break;
            }
        }
        
        /** @var list<string> $found */
        $found = FileSystem::scanDir($driversDirectory);
        throw BrowserDriverNotFoundException::forDirectory($driversDirectory, [
            ...self::$firefoxExecutables,
            ...self::$chromeExecutables
        ], $found);
    }
    
    public function returnClientQuietly(Client $client): void {
        try {
            $client->quit();
        } catch (PhpWebDriverExceptionInterface) {
        }
    }
    
    private function detectDrivers(string $driversDirectory): bool {
        $rootDirectory = __DIR__;
        $executableDirectory = DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'dbrekelmans' . DIRECTORY_SEPARATOR . 'bdi' . DIRECTORY_SEPARATOR . 'bdi';
        for ($i = 0; $i < 4; $i++) {
            $rootDirectory .= DIRECTORY_SEPARATOR . '..';
            if ($executable = realpath($rootDirectory . $executableDirectory)) {
                $command = sprintf('%s %s detect -vvv --no-interaction -- %s ', escapeshellarg(PHP_BINARY), escapeshellarg($executable), escapeshellarg($driversDirectory));
                return CLI::execute($command) === 0;
            }
        }
        return false;
    }
}
