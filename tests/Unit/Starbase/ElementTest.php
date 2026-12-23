<?php

declare(strict_types=1);

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\Starbase\Element;
use Mbolli\PhpVia\Testing\TestApp;
use Mbolli\PhpVia\Via;
use Twig\Markup;

function sliderElement(?ArrayObject $warnings = null): Element {
    $prop = static fn (string $attribute, string $type, array $values = []): array => ['attribute' => $attribute, 'type' => $type, 'values' => $values];

    return new Element(
        ['sb-slider' => [
            'value' => $prop('value', 'number'),
            'label' => $prop('label', 'string'),
            'showValue' => $prop('show-value', 'oneOf', [true, false]),
            'disabled' => $prop('disabled', 'boolean'),
            'marks' => $prop('marks', 'json'),
        ]],
        ['sb-slider'],
        $warnings === null ? null : static fn (string $message) => $warnings->append($message),
    );
}

describe('The sb() tag', function (): void {
    test('writes each type the way a component reads it', function (array $props, string $attributes): void {
        expect(sliderElement()->html('slider', $props))->toBe("<sb-slider{$attributes}></sb-slider>");
    })->with([
        'number and text' => [['value' => 1.5, 'label' => 'A "b" <c>'], ' value="1.5" label="A &quot;b&quot; &lt;c&gt;"'],
        'boolean on' => [['disabled' => true], ' disabled'],
        'boolean off' => [['disabled' => false], ''],
        'null' => [['label' => null], ''],
        'a oneOf writes false, by property or attribute name' => [['showValue' => false], ' show-value="false"'],
        'attribute name' => [['show-value' => false], ' show-value="false"'],
        'JSON' => [['marks' => [['at' => 1, 'label' => 'ü/']]], ' marks="[{&quot;at&quot;:1,&quot;label&quot;:&quot;ü/&quot;}]"'],
        'aria and data attributes' => [['aria-hidden' => false, 'data-on:change' => "@post('/x')"], ' aria-hidden="false" data-on:change="@post(&#039;/x&#039;)"'],
    ]);

    test('joins the list properties of sb-tree and sb-toc with spaces', function (): void {
        expect((new Element())->html('tree', ['expanded' => ['a', 'b'], 'value' => ['a']]))->toBe('<sb-tree expanded="a b" value="a"></sb-tree>')
            ->and((new Element())->html('toc', ['levels' => [2, 3]]))->toBe('<sb-toc levels="2 3"></sb-toc>')
            ->and((new Element())->html('select', ['value' => ['a']]))->toBe('<sb-select value="[&quot;a&quot;]"></sb-select>')
        ;
    });

    test('refuses a date, and warns about the text false for a boolean', function (): void {
        expect(fn () => sliderElement()->html('slider', ['label' => new DateTimeImmutable()]))->toThrow(InvalidArgumentException::class, 'format the date first');
        $warnings = new ArrayObject();
        sliderElement($warnings)->html('slider', ['disabled' => 'false']);

        expect($warnings->getArrayCopy())->toBe(["<sb-slider> reads the text 'false' for 'disabled' as true: pass the boolean false"]);
    });

    test('escapes content unless it is markup', function (): void {
        expect(sliderElement()->html('sb-slider', [], '<b>'))->toBe('<sb-slider>&lt;b&gt;</sb-slider>')
            ->and(sliderElement()->html('slider', [], new Markup('<b>x</b>', 'UTF-8')))->toBe('<sb-slider><b>x</b></sb-slider>')
        ;
    });

    test('refuses names that would break out of the tag', function (string $name, array $props): void {
        expect(fn () => sliderElement()->html($name, $props))->toThrow(InvalidArgumentException::class);
    })->with([['slider onload=x', []], ['slider', ['x y' => 1]], ['slider', ['a>' => 1]], ['slider', ['' => 1]]]);

    test('warns once about a misspelled property, a value it does not take and a component that is not installed', function (): void {
        $warnings = new ArrayObject();
        $element = sliderElement($warnings);
        $element->html('slider', ['labell' => 'x', 'showValue' => 'maybe', 'class' => 'a', 'aria-label' => 'b']);
        $element->html('slider', ['labell' => 'y']);
        $element->html('modal');

        expect($warnings->getArrayCopy())->toBe([
            "<sb-slider> has no property 'labell', did you mean 'label'?",
            "<sb-slider> takes true, false for 'showValue', got 'maybe'",
            '<sb-modal> is not installed: run vendor/bin/via-starbase add modal',
        ]);
    });

    test('a signal writes its value and binds the property, in a Twig template', function (): void {
        $dir = sys_get_temp_dir() . '/via-sb-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/t.html.twig', "<main id=\"m\">{{ sb('slider', {value: thrust, label: 'Thrust'}) }}</main>");

        try {
            $app = new TestApp((new Config())->withTemplateDir($dir), function (Via $via): void {
                $via->page('/', function (Context $c): void {
                    $c->signal(40, 'thrust');
                    $c->view('t.html.twig');
                });
            });
            expect($app->open('/')->html())->toMatch('#<sb-slider value="40" data-bind__prop\.value="thrust[^"]*" label="Thrust"></sb-slider>#');
            $app->shutdown();
        } finally {
            unlink($dir . '/t.html.twig');
            rmdir($dir);
        }
    });
});
