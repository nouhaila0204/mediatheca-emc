<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Security\CirculationAccess;
use App\Service\Import\BibliographicImport;
use App\Service\OpenLibraryService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class OpenLibraryController extends AbstractController
{
    private const string DRAFT = 'open_library_draft';
    private const string REPORT = 'open_library_report';

    #[AdminRoute(path: '/import/open-library', name: 'open_library', options: ['methods' => ['GET', 'POST']])]
    public function index(Request $request, BibliographicImport $import): Response
    {
        /** @var User $actor */
        $actor = $this->getUser();
        CirculationAccess::staff($actor);
        $session = $request->getSession();
        $state = ['preview' => null, 'result' => null, 'report' => null, 'error' => null, 'batchInput' => ''];
        if ($request->isMethod('GET')) {
            return $this->renderPage(array_replace($state, $session->remove(self::REPORT) ?? []));
        }

        $operation = $request->request->getString('operation');
        if (!in_array($operation, ['lookup', 'confirm', 'batch'], true)
            || !$this->isCsrfTokenValid('open-library-'.$operation, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Recharge la page puis soumets le formulaire à nouveau.');
        }

        if ($operation === 'lookup') {
            $result = $import->preview($request->request->getString('isbn'));
            if ($result['status'] !== 'preview') {
                $session->remove(self::DRAFT);

                return $this->renderPage(array_replace($state, ['result' => $result]));
            }
            $draft = ['token' => bin2hex(random_bytes(24)), 'record' => $result['record']];
            $session->set(self::DRAFT, $draft);

            return $this->renderPage(array_replace($state, [
                'preview' => $draft, 'candidates' => $import->candidates($draft['record']),
            ]));
        }

        if ($operation === 'batch') {
            try {
                $inputs = $this->batchInputs($request);
            } catch (\InvalidArgumentException $error) {
                return $this->renderPage(array_replace($state, [
                    'error' => $error->getMessage(), 'batchInput' => mb_substr($request->request->getString('isbns'), 0, 1000),
                ]), Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $session->set(self::REPORT, ['report' => $import->batch($inputs)]);

            return $this->redirectToRoute('admin_open_library', status: Response::HTTP_SEE_OTHER);
        }

        $draft = $session->get(self::DRAFT);
        if ($draft === null || !hash_equals($draft['token'], $request->request->getString('draft'))) {
            return $this->renderPage(array_replace($state, [
                'error' => 'Cet aperçu a expiré ou a été remplacé. Relance la recherche ISBN.',
            ]), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $record = $this->edited($request, $draft['record']);
        $choice = $request->request->getString('work_choice');
        $workId = ctype_digit($choice) && strlen($choice) < 11 ? (int) $choice : null;
        $authorChoices = array_map('intval', array_filter($request->request->all('author_links'), static fn ($value): bool =>
            is_string($value) && ctype_digit($value) && strlen($value) < 11));
        $result = $import->save($record, $workId, $authorChoices, $request->request->getBoolean('separate_authors'));
        if ($result['status'] === 'review' || $result['status'] === 'error') {
            $draft['record'] = $record;

            return $this->renderPage(array_replace($state, [
                'preview' => $draft, 'candidates' => $import->candidates($record), 'result' => $result,
            ]), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $session->remove(self::DRAFT);
        $session->set(self::REPORT, ['result' => $result]);

        return $this->redirectToRoute('admin_open_library', status: Response::HTTP_SEE_OTHER);
    }

    private function renderPage(array $state, int $status = 200): Response
    {
        $state['counts'] = array_count_values(array_column($state['report'] ?? [], 'status'));

        return $this->render('admin/open_library.html.twig', $state, new Response(status: $status));
    }

    private function edited(Request $request, array $record): array
    {
        $sourceAuthors = [];
        foreach ($record['authors'] as $author) {
            $sourceAuthors[mb_strtolower($author['name'])][] = $author;
        }
        $authors = [];
        foreach (preg_split('/\R/u', mb_substr($request->request->getString('authors'), 0, 6000)) ?: [] as $line) {
            $name = trim($line);
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            if (isset($authors[$key])) {
                continue;
            }
            $matches = $sourceAuthors[$key] ?? [];
            $authors[$key] = count($matches) === 1 ? $matches : ($matches ?: [['name' => $name, 'id' => null]]);
        }
        $record['authors'] = array_merge([], ...array_values($authors));
        foreach (['title', 'workTitle', 'publisher', 'date', 'language', 'description', 'cover'] as $field) {
            $value = trim($request->request->getString($field));
            $record[$field] = $value === '' ? null : mb_substr($value, 0, 5001);
        }
        if ($record['language'] !== null) {
            $record['language'] = strtolower($record['language']);
        }

        return $record;
    }

    /** @return list<string> */
    private function batchInputs(Request $request): array
    {
        $text = $request->request->getString('isbns');
        if (strlen($text) > 16_384 || !mb_check_encoding($text, 'UTF-8')) {
            throw new \InvalidArgumentException('Colle une liste UTF-8 de cinq ISBN au maximum.');
        }
        $inputs = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $text)), static fn (string $value): bool => $value !== ''));
        $file = $request->files->get('csv');
        if ($file !== null) {
            if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() > 16_384) {
                throw new \InvalidArgumentException('Le fichier CSV doit être lisible et ne pas dépasser 16 Kio.');
            }
            $contents = file_get_contents($file->getPathname());
            if ($contents === false || !mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
                throw new \InvalidArgumentException('Enregistre le fichier CSV au format UTF-8.');
            }
            $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
            $first = strtok($contents, "\r\n") ?: '';
            $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
            $stream = fopen('php://memory', 'w+');
            fwrite($stream, $contents);
            rewind($stream);
            try {
                $header = fgetcsv($stream, separator: $separator, escape: '');
                $column = $header === false ? false : array_search('isbn', array_map(static fn (?string $field): string => strtolower(trim($field ?? '')), $header), true);
                if ($column === false) {
                    rewind($stream);
                    $column = 0;
                }
                while (count($inputs) <= OpenLibraryService::MAX_BATCH && ($row = fgetcsv($stream, separator: $separator, escape: '')) !== false) {
                    $value = trim($row[$column] ?? '');
                    if ($value !== '') {
                        $inputs[] = $value;
                    }
                }
            } finally {
                fclose($stream);
            }
        }
        if ($inputs === [] || count($inputs) > OpenLibraryService::MAX_BATCH) {
            throw new \InvalidArgumentException('Le lot doit contenir de un à cinq ISBN, texte et fichier compris.');
        }

        return $inputs;
    }
}
