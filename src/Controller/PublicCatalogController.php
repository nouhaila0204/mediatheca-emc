<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\ContributorRole;
use App\Enum\DocumentType;
use App\Repository\PublicCatalogRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PublicCatalogController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(PublicCatalogRepository $catalog): Response
    {
        return $this->render('catalog/home.html.twig', [
            'popular' => $catalog->popular(), 'sites' => $catalog->sites(), 'types' => DocumentType::cases(),
        ]);
    }

    #[Route('/catalogue', name: 'app_catalog', methods: ['GET'])]
    public function index(Request $request, PublicCatalogRepository $catalog): Response
    {
        $terms = mb_substr(trim($request->query->getString('q')), 0, 160);
        $type = DocumentType::tryFrom($request->query->getString('type'))?->value ?? '';
        $sites = $catalog->sites();
        $site = $request->query->getInt('site');
        if (!in_array($site, array_map('intval', array_column($sites, 'id')), true)) {
            $site = 0;
        }
        $available = $request->query->getBoolean('disponible');
        $result = $catalog->search($terms, $type, $site, $available, $request->query->getInt('page', 1));

        return $this->render('catalog/index.html.twig', $result + [
            'filters' => ['q' => $terms, 'type' => $type, 'site' => $site, 'disponible' => $available],
            'sites' => $sites,
            'types' => DocumentType::cases(),
        ]);
    }

    #[Route('/catalogue/{id}', name: 'app_document', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function detail(int $id, PublicCatalogRepository $catalog): Response
    {
        $work = $catalog->detail($id) ?? throw $this->createNotFoundException('Ce document est introuvable.');

        return $this->render('catalog/detail.html.twig', [
            'work' => $work,
            'type' => DocumentType::from($work['document_type']),
            'contributorRoles' => array_column(ContributorRole::cases(), null, 'value'),
            'sites' => $catalog->sites(),
        ]);
    }
}
