<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class BenchController extends AbstractController {
    #[Route('/', methods: ['GET'])]
    public function page(Request $request, CsrfTokenManagerInterface $csrf): Response {
        return $this->render('page.html.twig', [
            'csrf' => $csrf->getToken('inc')->getValue(),
            'n' => $request->getSession()->get('n', 0),
            'live' => bench_live(),
            'rows' => bench_rows(),
        ]);
    }

    #[Route('/inc', methods: ['POST'])]
    public function inc(Request $request): Response {
        if (!$this->isCsrfTokenValid('inc', $request->headers->get('X-CSRF-TOKEN'))) {
            return new Response(status: 403);
        }
        $session = $request->getSession();
        $session->set('n', $n = $session->get('n', 0) + 1);

        return $this->render('count.html.twig', ['n' => $n]);
    }

    #[Route('/live', methods: ['GET'])]
    public function live(): Response {
        return $this->render('live.html.twig', ['live' => bench_live()]);
    }
}
