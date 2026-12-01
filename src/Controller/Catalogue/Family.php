<?php

namespace App\Controller\Catalogue;

use App\Catalogue\Catalogue;
use App\Content\Documentation;
use App\Site\Locale;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A family: no page between the reader and its documentation - its own package's manual (the
 * family's core, where the providers are listed, each linked to its own manual). The JavaScript
 * libraries, a family with no core, have a page that lists them, each linked to its manual.
 */
class Family extends AbstractController
{
    public function __construct(
        private readonly Catalogue $catalogue,
        private readonly Documentation $documentation,
    ) {
    }

    #[Route(['en' => '/families/{family}', 'fr' => '/fr/familles/{family}'], name: 'app_family', requirements: ['family' => 'omni[a-z]+|libraries|contracts'], methods: ['GET'])]
    public function __invoke(Request $request, string $family): Response
    {
        $entry = $this->catalogue->family($family) ?? throw $this->createNotFoundException(sprintf('No family "%s".', $family));
        $own = $entry->getOwn();
        $manual = null !== $own ? $this->documentation->manualOf($own->getName()) : null;
        if (null !== $manual) {
            return $this->redirectToRoute('app_manual', ['key' => $manual->key, 'series' => $manual->default], Response::HTTP_MOVED_PERMANENTLY);
        }
        if (null === $own ? 'libraries' !== $family : !$entry->hasPage()) {
            throw $this->createNotFoundException(sprintf('No family "%s".', $family));
        }

        return $this->render('client/catalogue/family.html.twig', [
            'family' => $entry,
            'own' => $own,
            'members' => $entry->getMembers(),
            'manual' => null,
            'phrase' => $entry->phrase(Locale::of($request)),
            'text' => $entry->text(Locale::of($request)),
        ]);
    }
}
