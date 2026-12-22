<?php

declare(strict_types=1);

namespace Mbolli\PhpVia\Support;

use OpenSwoole\Coroutine;
use OpenSwoole\Server;

/**
 * Runs a function in one of the server's task workers and brings back what it returns.
 *
 * @internal See Context::offload()
 */
final class Offload {
    /**
     * @param list<mixed> $args
     *
     * @throws \InvalidArgumentException for a function another process cannot find
     * @throws \RuntimeException         when the function threw, no answer came in time or it could not be sent
     */
    public static function run(Server $server, callable $task, array $args, float $timeout): mixed {
        $name = self::name($task);
        $job = [$name, $args];
        // Outside a coroutine, such as in a synchronous callback, only the blocking call works.
        $answer = Coroutine::getCid() > 0
            ? ($server->taskCo([$job], $timeout)[0] ?? false)
            : $server->taskwait($job, $timeout);
        if (!\is_array($answer)) {
            throw new \RuntimeException("offload({$name}) got no answer within {$timeout} s. A task worker that is busy finishes its job first; see Config::withTaskWorkers().");
        }

        return self::unwrap($name, $answer);
    }

    /**
     * As run(), in this process: without a server, or in a task worker already. What crosses is copied all the same.
     *
     * @param list<mixed> $args
     */
    public static function runHere(callable $task, array $args): mixed {
        $name = self::name($task);
        [, $args] = unserialize(serialize([$name, $args]));

        return self::unwrap($name, unserialize(serialize(self::answer([$name, $args]))));
    }

    /**
     * In the task worker.
     *
     * @param array{string, list<mixed>} $job
     *
     * @return array{ok: bool, value: mixed}
     */
    public static function answer(array $job): array {
        [$name, $args] = $job;

        try {
            if (!\is_callable($name)) {
                throw new \LogicException('the task worker does not know it; is it autoloaded, and is the method public?');
            }

            return ['ok' => true, 'value' => $name(...$args)];
        } catch (\Throwable $e) {
            return ['ok' => false, 'value' => Logger::describe($e)];
        }
    }

    /** 'function' or 'Class::method', which another process can call. */
    public static function name(callable $task): string {
        if (\is_string($task)) {
            return $task;
        }
        if (\is_array($task) && \is_string($task[0])) {
            return $task[0] . '::' . $task[1];
        }
        if ($task instanceof \Closure) {
            $f = new \ReflectionFunction($task);
            if (!$f->isAnonymous() && $f->getClosureThis() === null) {
                $class = $f->getClosureCalledClass()?->getName();

                return $class === null ? $f->getName() : $class . '::' . $f->getName();
            }
        }

        throw new \InvalidArgumentException('offload() runs in another process, so it takes a function or a static method, such as '
            . 'Report::build(...), and its arguments as the second parameter. Closures and methods of an object stay in this one.');
    }

    /** @param array<array-key, mixed> $answer */
    private static function unwrap(string $name, array $answer): mixed {
        if ($answer['ok'] === true) {
            return $answer['value'];
        }

        throw new \RuntimeException("offload({$name}) failed: {$answer['value']}");
    }
}
