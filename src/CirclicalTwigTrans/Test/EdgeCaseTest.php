<?php

namespace CirclicalTwigTrans\Test;

use CirclicalTwigTrans\Factory\TransDefaultDomainFactory;
use CirclicalTwigTrans\Model\Twig\Parser\TransParser;
use CirclicalTwigTrans\Model\Twig\Trans;
use CirclicalTwigTrans\Model\Twig\TransDefaultDomain;
use CirclicalTwigTrans\Model\Twig\TransNode;
use Psr\Container\ContainerInterface;
use Laminas\Mvc\I18n\Translator;
use Laminas\View\View;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Node\Node;
use ZfcTwig\View\TwigRenderer;
use ZfcTwig\View\TwigResolver;

class EdgeCaseTest extends TestCase
{
    private function render(string $template, array $variables = []): string
    {
        $chain = new ChainLoader();
        $chain->addLoader(new ArrayLoader(['template.twig' => $template]));
        $environment = new Environment($chain);
        $renderer = new TwigRenderer(new View(), $chain, $environment, new TwigResolver($environment));

        require_once __DIR__ . '/TestTranslator.php';
        $environment->addExtension(new Trans($renderer, new Translator(new \TestTranslator())));
        $environment->addExtension(new TransDefaultDomain($renderer));

        return $environment->render('template.twig', $variables);
    }

    public function testDomainTranslationSubstitutesVariables()
    {
        $this->assertSame('Hello Ada!', $this->render('{% trans from "domain" %}Hello {{ name }}!{% endtrans %}', ['name' => 'Ada']));
    }

    public function testDomainTranslationUnwrapsFilteredVariables()
    {
        // Filters are stripped down to the underlying variable name when building the message id.
        $this->assertSame('Hello Ada!', $this->render('{% trans from "domain" %}Hello {{ name|upper }}!{% endtrans %}', ['name' => 'Ada']));
    }

    public function testPluralWithoutVariablesPicksPluralForm()
    {
        $template = '{% trans %}One duck.{% plural ducks %}Many ducks.{% endtrans %}';
        $this->assertSame('One duck.', $this->render($template, ['ducks' => 1]));
        $this->assertSame('Many ducks.', $this->render($template, ['ducks' => 3]));
    }

    public function testPluralFromDomainWithoutVariables()
    {
        $template = '{% trans from "domain" %}One goose.{% plural geese %}Many geese.{% endtrans %}';
        $this->assertSame('Many geese.', $this->render($template, ['geese' => 2]));
    }

    public function testBodyThatIsOnlyAVariable()
    {
        $this->assertSame('Ada', $this->render('{% trans %}{{ name }}{% endtrans %}', ['name' => 'Ada']));
    }

    public function testDomainBodyThatIsOnlyAVariable()
    {
        $this->assertSame('Ada', $this->render('{% trans from "domain" %}{{ name }}{% endtrans %}', ['name' => 'Ada']));
    }

    public function testDomainBodyThatIsOnlyText()
    {
        $this->assertSame('Hello', $this->render('{% trans from "domain" %}Hello{% endtrans %}'));
    }

    /**
     * @dataProvider tagsInsideDomainTranslation
     */
    public function testTagsInsideDomainTranslationAreASyntaxError(string $template)
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('tags such as {% apply %} or {% set %} are not supported');
        $this->render($template, ['name' => 'Ada', 'count' => 2]);
    }

    public static function tagsInsideDomainTranslation(): array
    {
        return [
            'apply in body' => ['{% trans from "domain" %}Hello {% apply upper %}{{ name }}{% endapply %}!{% endtrans %}'],
            'set in body' => ['{% trans from "domain" %}Hello {% set x = 1 %}{{ name }}{% endtrans %}'],
            'apply in plural' => ['{% trans from "domain" %}One {{ name }}{% plural count %}Many {% apply upper %}{{ name }}{% endapply %}{% endtrans %}'],
        ];
    }

    public function testFilteredVariableOutsideDomainIsASyntaxError()
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessage('can only contain references to simple variables');
        $this->render('{% trans %}Hello {{ name|upper }}{% endtrans %}', ['name' => 'Ada']);
    }

    public function testInlineEmptyStringIsRejected()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('You are attempting to translate an empty string');
        $this->render('{% trans "" %}');
    }

    public function testWhitespaceOnlyBodyIsRejected()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('You are attempting to translate a blank string');
        $this->render('{% trans %}   {% endtrans %}');
    }

    public function testEmptyBodyIsRejected()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('You are attempting to translate a empty string');
        $this->render('{% trans %}{% endtrans %}');
    }

    public function testExtensionNames()
    {
        $renderer = $this->createMock(TwigRenderer::class);
        $this->assertSame('circlical-translator', (new Trans($renderer, $this->createMock(Translator::class)))->getName());
        $this->assertSame('circlical-translatordomain', (new TransDefaultDomain($renderer))->getName());
    }

    public function testNodeExposesTransParser()
    {
        $parsers = (new TransNode(new Node(), null, null, null, null, 1))->getTokenParsers();
        $this->assertCount(1, $parsers);
        $this->assertInstanceOf(TransParser::class, $parsers[0]);
    }

    public function testDefaultDomainFactoryUsesTheTwigRenderer()
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->once())
            ->method('get')
            ->with('ZfcTwigRenderer')
            ->willReturn($this->createMock(TwigRenderer::class));

        $this->assertInstanceOf(TransDefaultDomain::class, (new TransDefaultDomainFactory())($container, TransDefaultDomain::class));
    }
}
