<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\ContentFiles;
use App\Support\Admin\ContentHistory;
use App\Support\Admin\ContentSections;
use App\Support\ZipStream;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * La sauvegarde du site à télécharger (un fichier .zip) : tous les textes, coordonnées et listes modifiés depuis l'admin
 * (un fichier lisible) et, au choix, les images envoyées depuis l'admin. Ni les messages des visiteurs, ni les comptes
 * de l'admin n'y sont mis. Les photos d'origine font partie du code du site : elles n'y sont pas non plus.
 *
 * Le téléchargement passe par un lien temporaire signé : c'est le navigateur qui télécharge (progression, reprise),
 * et non la page qui attendrait sans rien montrer sur une connexion lente.
 */
class BackupController extends Controller
{
    /** Le poids des deux sauvegardes, pour le dire avant le téléchargement. */
    public function info(): JsonResponse
    {
        [$strings, $files] = $this->plan(true);
        $textOnly = ['LISEZMOI.txt' => $this->readme(false)] + $strings;

        return response()->json([
            'photos_count' => count($files),
            'full_bytes' => ZipStream::totalSize($this->sizes($strings, $files)),
            'text_bytes' => ZipStream::totalSize($this->sizes($textOnly, [])),
        ]);
    }

    /** Un lien de téléchargement valable 15 minutes, ouvert ensuite par le navigateur. */
    public function link(Request $request): JsonResponse
    {
        $path = URL::temporarySignedRoute('admin.backup.download', now()->addMinutes(15), [
            'photos' => $request->boolean('photos', true) ? 1 : 0,
        ], absolute: false);

        return response()->json(['path' => $path]);
    }

    public function download(Request $request): StreamedResponse
    {
        $photos = $request->boolean('photos', true);
        [$strings, $files] = $this->plan($photos);
        $name = 'sauvegarde-mont-passot-'.($photos ? 'complete' : 'textes').'-'.now('Indian/Antananarivo')->format('Y-m-d-Hi').'.zip';

        return response()->streamDownload(function () use ($strings, $files): void {
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }

            $zip = new ZipStream(fopen('php://output', 'wb'));

            foreach ($strings as $entry => $content) {
                $zip->addString($entry, $content);
            }

            foreach ($files as $entry => [$absolute]) {
                $zip->addFile($entry, $absolute);
            }

            $zip->finish();
        }, $name, [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store',
            // La taille exacte est connue d'avance : le navigateur montre la progression et le temps restant.
            'Content-Length' => (string) ZipStream::totalSize($this->sizes($strings, $files)),
        ]);
    }

    /**
     * Ce qui entre dans l'archive : les deux textes, et les images envoyées que le site utilise (publiées ou en attente).
     *
     * @return array{0: array<string, string>, 1: array<string, array{0: string, 1: int}>} textes (nom => contenu), images (nom => [chemin, taille])
     */
    private function plan(bool $photos): array
    {
        $strings = [
            'LISEZMOI.txt' => $this->readme($photos),
            'contenu.json' => (string) json_encode($this->content(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
        ];
        $files = [];

        if ($photos) {
            $disk = Storage::disk('public');

            foreach (array_keys(ContentFiles::liveFiles()) as $path) {
                $absolute = $disk->path($path);

                if (is_file($absolute)) {
                    $files['images/'.$path] = [$absolute, (int) filesize($absolute)];
                }
            }

            ksort($files);
        }

        return [$strings, $files];
    }

    /**
     * @param  array<string, string>  $strings
     * @param  array<string, array{0: string, 1: int}>  $files
     * @return array<string, int>
     */
    private function sizes(array $strings, array $files): array
    {
        return [...array_map('strlen', $strings), ...array_map(fn (array $file): int => $file[1], $files)];
    }

    /**
     * Le contenu de chaque écran de l'admin : ses lignes telles qu'elles sont en base (version publique et brouillons).
     *
     * @return array<string, mixed>
     */
    private function content(): array
    {
        $sections = [];

        foreach (ContentSections::SECTIONS as $key => $section) {
            foreach (ContentHistory::sources($key) as $model => $page) {
                $sections[$section['label']][class_basename($model)] = ContentHistory::query($model, $page)->orderBy('id')->get()
                    ->map(fn (object $row): array => (array) $row)
                    ->all();
            }
        }

        return [
            'sauvegarde_du' => now()->toIso8601String(),
            'site' => config('app.url'),
            'ecrans' => $sections,
        ];
    }

    private function readme(bool $photos): string
    {
        $date = now('Indian/Antananarivo')->locale('fr')->translatedFormat('j F Y à H:i');
        $images = $photos
            ? '  - images/ : les images envoyées depuis l\'administration (photos remplacées, équipe, galerie, circuits...).'
            : '  - Les images ne sont PAS dans cette sauvegarde-ci (sauvegarde des textes seulement).';

        return <<<TXT
        SAUVEGARDE DU SITE MONT PASSOT — {$date} (heure de Madagascar)

        Contenu de cette archive :
          - contenu.json : tous les textes (5 langues), coordonnées, équipe, circuits, produits, galerie et partenaires,
            écran par écran, avec les modifications en attente de publication.
        {$images}

        Ce qui n'est PAS dans la sauvegarde, volontairement : les messages des visiteurs, les comptes et mots de passe
        de l'administration. Les photos d'origine du site font partie de son code : elles sont gardées avec lui.

        Gardez ce fichier en lieu sûr. Pour remettre le site dans cet état, donnez-le à la personne qui s'occupe du site :
        cette archive contient tout ce qu'il lui faut.

        Pour simplement revenir en arrière après une erreur, inutile de passer par ici : utilisez « Historique et
        sauvegarde » dans l'administration, c'est immédiat.
        TXT;
    }
}
