<?php

namespace App\Controller\Main;

use App\Catalogue\Catalogue;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The site's own pages: the home page (Omni and its turning suffix, the
 * foundation - the core, the families, the bridges - and apart, optional,
 * the prepared structures), how to support the project, the legal pages
 * and the page for unknown addresses. Every route is localized: English at
 * the root, French under /fr.
 */
class Support extends AbstractController
{
    #[Route(['en' => '/support', 'fr' => '/fr/soutenir'], name: 'app_support', methods: ['GET'])]
    public function __invoke(Catalogue $catalogue): Response
    {
        return $this->render('client/support.html.twig', ['counts' => $catalogue->counts()]);
    }
}
