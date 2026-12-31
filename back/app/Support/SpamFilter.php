<?php

namespace App\Support;

use App\Http\Requests\StoreContactMessageRequest;
use App\Models\ContactMessage;

/**
 * Reconnaît les messages suspects du formulaire de contact (publicités envoyées par des robots). Un message suspect est
 * gardé dans le dossier « Indésirables » de la messagerie, sans e-mail ni notification : l'admin peut toujours le
 * remettre avec les autres.
 */
final class SpamFilter
{
    /** L'admin a rangé le message lui-même. */
    public const string MANUAL = 'manual';

    /**
     * Pourquoi un message est rangé dans « Indésirables », pour l'admin.
     *
     * @var array<string, string>
     */
    public const array REASONS = [
        'hidden_field' => 'Il a rempli une case invisible de la page Contact, ce que font les robots.',
        'no_page' => 'Il a été envoyé par un programme, sans passer par la page Contact.',
        'links' => 'Il contient beaucoup de liens, ou des liens cachés dans du code.',
        'known' => 'Il a la même adresse ou le même texte qu\'un message que vous avez rangé ici.',
        self::MANUAL => 'Vous l\'avez rangé ici.',
    ];

    /** À partir de ce nombre de liens, un message est suspect (un vrai client peut en mettre un ou deux). */
    private const int TOO_MANY_LINKS = 3;

    /** La raison de ranger ce message dans « Indésirables » (clé de REASONS), ou null. */
    public static function reason(StoreContactMessageRequest $request): ?string
    {
        return match (true) {
            $request->isFromRobot() => 'hidden_field',
            // La page Contact envoie toujours une langue. Une langue inconnue n'est pas suspecte : le navigateur du
            // visiteur traduit peut-être la page (« es », « ru »).
            ! $request->filled('lang') => 'no_page',
            self::hasTooManyLinks($request->string('name')->toString(), $request->string('message')->toString()) => 'links',
            self::looksLikeRejected($request->string('email')->toString(), $request->string('message')->toString()) => 'known',
            default => null,
        };
    }

    private static function hasTooManyLinks(string $name, string $message): bool
    {
        $link = '#https?://|\bwww\.#i';

        return preg_match_all($link, $message) >= self::TOO_MANY_LINKS
            || preg_match('#<a\s[^>]*href|\[(url|link)\b#i', $message) === 1
            || preg_match($link, $name) === 1;
    }

    /** Même adresse ou même texte qu'un message rangé par l'admin, sauf si un message de cette adresse est avec les autres. */
    private static function looksLikeRejected(string $email, string $message): bool
    {
        return ContactMessage::query()
            ->where('spam_reason', self::MANUAL)
            ->where(fn ($query) => $query->where('email', $email)->orWhere('message', $message))
            ->exists()
            && ContactMessage::query()->inbox()->where('email', $email)->doesntExist();
    }
}
