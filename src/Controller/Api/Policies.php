<?php

namespace App\Controller\Api;

use App\Catalogue\Api\ApiPages;
use App\Catalogue\Api\Directory;
use App\Catalogue\Api\Policy;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Every provider and its usage policy in one table (/apis/policies), filtered by family and by commercial use in
 * the reader's browser: the public face of "each provider declares its rules".
 */
class Policies extends AbstractController
{
    public function __construct(
        private readonly Directory $directory,
        private readonly ApiPages $pages,
    ) {
    }

    #[Route(['en' => '/apis/policies', 'fr' => '/fr/api/politiques'], name: 'app_api_policies', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('client/apis/policies.html.twig', [
            'families' => $this->directory->families(),
            'providers' => $this->directory->providers(),
            'commercials' => [...Policy::PERMISSIONS, 'undeclared'],
            'counts' => $this->directory->counts(),
            'family_pages' => $this->pages->familyPages(),
        ]);
    }
}
