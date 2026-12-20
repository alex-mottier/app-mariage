<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;
use Throwable;

/**
 * Processeur Monolog (tâche 31b, S2) : remplace le jeton d'un lien d'invitation (`/i/{token}` et `/invitation/{token}`, avec ou sans barre
 * oblique initiale) par `[redacted]` dans le message et dans tout le contexte et le champ `extra` d'une ligne de journal.
 * Une exception du contexte dont le message contient un lien est remplacée par une description sans jeton (classe, message
 * nettoyé, fichier et ligne) : la pile n'est pas gardée dans ce seul cas. Toute la chaîne `previous` est parcourue : un lien
 * à n'importe quel niveau remplace l'exception entière par la description de la chaîne. Sur-masque volontairement tout `i/<texte>`.
 * Aucun état : sans danger en mode worker.
 */
final readonly class RedactInvitationLinks implements ProcessorInterface
{
    private const string PATTERN = '#(?<![A-Za-z0-9_])(/?(?:i|invitation)/)[^\s/?\\#"\'<>]+#';

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: self::redactString($record->message),
            context: self::redactArray($record->context),
            extra: self::redactArray($record->extra),
        );
    }

    public static function redactString(string $value): string
    {
        return preg_replace(self::PATTERN, '$1[redacted]', $value) ?? '[redacted]';
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function redactArray(array $values): array
    {
        return array_map(self::redactValue(...), $values);
    }

    private static function redactValue(mixed $value): mixed
    {
        return match (true) {
            is_string($value) => self::redactString($value),
            is_array($value) => self::redactArray($value),
            $value instanceof Throwable => self::redactThrowable($value),
            default => $value,
        };
    }

    private static function redactThrowable(Throwable $throwable): Throwable|string
    {
        $leaks = false;
        $parts = [];

        for ($current = $throwable; $current !== null; $current = $current->getPrevious()) {
            $message = $current->getMessage();
            $clean = self::redactString($message);
            $leaks = $leaks || $clean !== $message;
            $parts[] = sprintf('[%s] %s at %s:%d', $current::class, $clean, $current->getFile(), $current->getLine());
        }

        return $leaks ? implode(' <- previous: ', $parts) : $throwable;
    }
}
