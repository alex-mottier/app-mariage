<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Envoi d'un tableur (tâche 25) : un fichier (CSV, XLSX) **ou** du texte collé depuis un tableur. L'accès est refusé avant, par la
 * route (`can:guests.edit`). Seule la taille est contrôlée ici (2 Mo) : le format se déduit du contenu et le reste des défenses
 * (lignes, colonnes, archive piégée) est celui de `SpreadsheetReader` ; le nom et le type MIME annoncés par le client ne
 * servent à rien. Le texte collé et le fichier ne sont jamais copiés dans la session après une erreur (`dontFlash` de `bootstrap/app.php`).
 */
final class StageGuestImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxBytes = config()->integer('guests.import.max_bytes');

        return [
            'file' => ['required_without:text', 'nullable', 'file', 'max:'.intdiv($maxBytes, 1024)],
            'text' => ['required_without:file', 'nullable', 'string', 'max:'.$maxBytes],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file' => 'fichier', 'text' => 'texte collé'];
    }

    public function content(): string
    {
        $file = $this->file('file');

        if ($file instanceof UploadedFile) {
            return (string) file_get_contents($file->getPathname());
        }

        return $this->string('text')->toString();
    }

    /** Champ en erreur : celui que l'utilisateur a rempli. */
    public function source(): string
    {
        return $this->file('file') instanceof UploadedFile ? 'file' : 'text';
    }
}
