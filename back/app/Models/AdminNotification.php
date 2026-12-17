<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une notification de la cloche de l'admin, créée par le site lui-même, jamais par un formulaire de l'admin.
 */
#[Fillable(['type', 'title', 'body', 'link', 'contact_message_id'])]
class AdminNotification extends Model
{
    /** Les plus anciennes sont effacées au-delà. */
    public const int KEEP = 200;

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ContactMessage, $this>
     */
    public function contactMessage(): BelongsTo
    {
        return $this->belongsTo(ContactMessage::class);
    }

    public static function notifyNewMessage(ContactMessage $message): self
    {
        return self::add([
            'type' => 'new_message',
            'title' => 'Nouveau message de '.$message->name,
            'body' => $message->subject,
            'link' => '/messages/'.$message->id,
            'contact_message_id' => $message->id,
        ]);
    }

    /**
     * L'e-mail d'un nouveau message n'a pas pu partir vers ces adresses (le message, lui, est bien enregistré).
     *
     * @param  list<string>  $addresses
     */
    public static function notifyMailFailed(ContactMessage $message, array $addresses): self
    {
        return self::add([
            'type' => 'mail_failed',
            'title' => 'L\'e-mail du message de '.$message->name.' n\'a pas pu partir',
            'body' => 'Vers '.implode(', ', $addresses).'. Le message est bien arrivé dans « Messages » ; vérifiez les adresses dans « Notifications ».',
            'link' => '/messages/'.$message->id,
            'contact_message_id' => $message->id,
        ]);
    }

    /** Marque comme lues les notifications d'un message (il vient d'être ouvert). */
    public static function readFor(ContactMessage $message): void
    {
        self::query()->where('contact_message_id', $message->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private static function add(array $attributes): self
    {
        $notification = self::query()->create($attributes);

        $oldest = self::query()->orderByDesc('id')->skip(self::KEEP)->value('id');
        if ($oldest !== null) {
            self::query()->where('id', '<=', $oldest)->delete();
        }

        return $notification;
    }
}
