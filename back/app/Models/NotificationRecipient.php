<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Une adresse qui reçoit un e-mail à chaque nouveau message du formulaire de contact. */
#[Fillable(['email'])]
class NotificationRecipient extends Model
{
    public const int MAX = 5;

    /**
     * Les adresses à prévenir : celles choisies dans l'admin, sinon celle réglée sur le serveur (MAIL_TO_ADDRESS).
     *
     * @return list<string>
     */
    public static function addresses(): array
    {
        $chosen = self::query()->orderBy('id')->pluck('email')->all();

        return $chosen !== [] ? $chosen : array_values(array_filter([config('mail.to.address')]));
    }
}
