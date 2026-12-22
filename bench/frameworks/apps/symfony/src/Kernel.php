<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\MercureBundle\MercureBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class Kernel extends BaseKernel {
    use MicroKernelTrait;

    public function registerBundles(): iterable {
        yield new FrameworkBundle();

        yield new TwigBundle();
        if ($this->environment === 'mercure') {
            yield new MercureBundle();
        }
    }

    public function getCacheDir(): string {
        return $this->getProjectDir() . '/var/cache/' . $this->environment;
    }

    public function getLogDir(): string {
        return '/tmp/symfony-log';
    }

    private function configureContainer(ContainerConfigurator $c): void {
        $c->extension('framework', [
            'secret' => 'benchmark-only',
            'session' => ['handler_id' => 'session.handler.native_file', 'save_path' => '/tmp/sessions', 'cookie_samesite' => 'lax'],
            'csrf_protection' => true,
            'http_method_override' => false,
        ]);
        $c->extension('twig', ['default_path' => '%kernel.project_dir%/templates']);
        $c->parameters()->set('.container.dumper.inline_factories', true);
        $c->services()->load('App\\Controller\\', __DIR__ . '/Controller')->autowire()->autoconfigure()->public();
        if ($this->environment === 'mercure') {
            $c->extension('mercure', ['hubs' => ['default' => [
                'url' => 'http://127.0.0.1:3000/.well-known/mercure',
                'jwt' => ['secret' => 'benchmark-only-benchmark-only-benchmark-only', 'publish' => ['*'], 'claims' => ['iss' => 'bench', 'sub' => 'bench', 'client_id' => 'bench']],
            ]]]);
            $c->services()->load('App\\Mercure\\', __DIR__ . '/Mercure')->autowire()->autoconfigure()->public();
        }
    }

    private function configureRoutes(RoutingConfigurator $routes): void {
        $routes->import(__DIR__ . '/Controller', 'attribute');
        if ($this->environment === 'mercure') {
            $routes->import(__DIR__ . '/Mercure', 'attribute');
        }
    }
}
