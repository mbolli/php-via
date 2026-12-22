<?php

declare(strict_types=1);

namespace App\Mercure;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Routing\Attribute\Route;

final class BumpController extends AbstractController {
    /** Change the shared number and publish the fragment, once for all open tabs. */
    #[Route('/bump', methods: ['POST'])]
    public function __invoke(HubInterface $hub): Response {
        file_put_contents('/dev/shm/bench-live', (string) (bench_live() + 1), LOCK_EX);
        $hub->publish(new Update('ticker', $this->renderView('live.html.twig', ['live' => bench_live()])));

        return new Response('ok');
    }
}
