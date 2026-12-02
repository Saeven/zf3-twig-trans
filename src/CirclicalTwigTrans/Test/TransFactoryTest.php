<?php

namespace CirclicalTwigTrans\Test;

use CirclicalTwigTrans\Factory\TransFactory;
use CirclicalTwigTrans\Model\Twig\Trans;
use Psr\Container\ContainerInterface;
use Laminas\Mvc\I18n\Translator;
use PHPUnit\Framework\TestCase;
use ZfcTwig\View\TwigRenderer;

class TransFactoryTest extends TestCase
{
    private function container(array $patterns): ContainerInterface
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnMap([
            ['config', ['translator' => ['translation_file_patterns' => $patterns]]],
            ['ZfcTwigRenderer', $this->createMock(TwigRenderer::class)],
            ['translator', $this->createMock(Translator::class)],
        ]);

        return $container;
    }

    public function testBindsEachDomainAndBuildsTheExtension()
    {
        $languageDir = __DIR__ . '/language';
        $trans = (new TransFactory())($this->container([
            ['text_domain' => 'factory-domain-a', 'base_dir' => $languageDir],
            ['text_domain' => 'factory-domain-b', 'base_dir' => $languageDir],
        ]), Trans::class);

        $this->assertInstanceOf(Trans::class, $trans);

        if (PHP_VERSION_ID < 80000) {
            // bindtextdomain() can only be queried (null directory) from PHP 8 onward
            return;
        }

        $this->assertSame(realpath($languageDir), bindtextdomain('factory-domain-a', null));
        $this->assertSame(realpath($languageDir), bindtextdomain('factory-domain-b', null));
        $this->assertSame('UTF-8', bind_textdomain_codeset('factory-domain-a', null));
    }

    public function testRejectsAPatternWithoutADomain()
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The domain for configuration Some\Module was not set.  Every module must have a distinct text_domain set');
        (new TransFactory())($this->container([
            ['namespace' => 'Some\Module', 'base_dir' => __DIR__],
        ]), Trans::class);
    }

    public function testRejectsADomainConfiguredTwice()
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("The domain with name 'twice' was configured more than once.");
        (new TransFactory())($this->container([
            ['text_domain' => 'twice', 'base_dir' => __DIR__],
            ['text_domain' => 'twice', 'base_dir' => __DIR__],
        ]), Trans::class);
    }
}
