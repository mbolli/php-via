<?php

declare(strict_types=1);

namespace App\Mercure;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Routing\Attribute\Route;

final class PaintController extends AbstractController {
    /** Paint a cell and publish the board, once for all open tabs. */
    #[Route('/paint-publish', methods: ['POST'])]
    public function __invoke(Request $request, HubInterface $hub): Response {
        if (!$this->isCsrfTokenValid('inc', $request->headers->get('X-CSRF-TOKEN'))) {
            return new Response(status: 403);
        }
        $board = bench_paint($request->query->getInt('cell'), $request->query->getInt('colour'));
        $hub->publish(new Update('board', $this->renderView('board.html.twig', ['board' => $board])));

        return new Response('ok');
    }
}
