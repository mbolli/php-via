<?php

declare(strict_types=1);

use Mbolli\PhpVia\Config;
use Mbolli\PhpVia\Context;
use Mbolli\PhpVia\Support\Offload;
use Mbolli\PhpVia\Testing\TestApp;
use Mbolli\PhpVia\Via;

final class OffloadJobs {
    public static function sum(int ...$n): int {
        return array_sum($n);
    }

    public static function fail(): never {
        throw new DomainException('no data');
    }

    public function method(): void {}
}

test('a function or static method has a name another process can call', function (): void {
    expect(Offload::name(OffloadJobs::sum(...)))->toBe('OffloadJobs::sum')
        ->and(Offload::name([OffloadJobs::class, 'sum']))->toBe('OffloadJobs::sum')
        ->and(Offload::name('OffloadJobs::sum'))->toBe('OffloadJobs::sum')
        ->and(Offload::name(strtoupper(...)))->toBe('strtoupper')
    ;
});

test('closures and methods of an object are refused', function (): void {
    expect(static fn () => Offload::name(static fn (): int => 1))->toThrow(InvalidArgumentException::class, 'Report::build(...)')
        ->and(static fn () => Offload::name((new OffloadJobs())->method(...)))->toThrow(InvalidArgumentException::class)
        ->and(static fn () => Offload::name([new OffloadJobs(), 'method']))->toThrow(InvalidArgumentException::class)
    ;
});

test('without a server offload() runs the function in this process', function (): void {
    $app = new TestApp(new Config(), function (Via $via): void {
        $via->page('/', function (Context $c): void {
            $sum = $c->signal(0, 'sum');
            $error = $c->signal('', 'error');
            $c->action(function (Context $c) use ($sum): void { $sum->setValue($c->offload(OffloadJobs::sum(...), [1, 2, 3])); }, 'sum');
            $c->action(function (Context $c) use ($error): void {
                try {
                    $c->offload(OffloadJobs::fail(...));
                } catch (RuntimeException $e) {
                    $error->setValue($e->getMessage());
                }
            }, 'fail');
            $c->view(fn (): string => '<main id="m"></main>');
        });
    });
    $tab = $app->open('/');
    $tab->action('sum');
    $tab->action('fail');

    expect($tab->signal('sum'))->toBe(6)->and($tab->signal('error'))->toContain('OffloadJobs::fail', 'no data');
    $app->shutdown();
});
