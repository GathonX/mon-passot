<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\NotificationTestMail;
use App\Models\AdminNotification;
use App\Models\NotificationRecipient;
use App\Support\Admin\ValidationMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * La cloche de l'admin et l'écran « Notifications » : ce qui est arrivé sur le site (nouveau message, e-mail qui n'a
 * pas pu partir), et les adresses qui reçoivent un e-mail à chaque nouveau message.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = min(100, max(1, $request->integer('limit', 50)));

        return response()->json([
            'items' => AdminNotification::query()->latest('id')->limit($limit)->get()->map($this->item(...))->all(),
            'unread' => AdminNotification::query()->whereNull('read_at')->count(),
            'total' => AdminNotification::query()->count(),
        ]);
    }

    public function read(AdminNotification $notification): JsonResponse
    {
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        return $this->index(request());
    }

    /** Tout marquer comme lu (les messages, eux, gardent leur état « non lu » dans « Messages »). */
    public function readAll(): JsonResponse
    {
        AdminNotification::query()->whereNull('read_at')->update(['read_at' => now()]);

        return $this->index(request());
    }

    public function destroy(AdminNotification $notification): JsonResponse
    {
        $notification->delete();

        return $this->index(request());
    }

    public function destroyAll(): JsonResponse
    {
        AdminNotification::query()->delete();

        return $this->index(request());
    }

    public function recipients(): JsonResponse
    {
        return response()->json($this->recipientList());
    }

    /** Les adresses qui reçoivent un e-mail à chaque nouveau message (aucune : l'adresse réglée sur le serveur). */
    public function updateRecipients(Request $request): JsonResponse
    {
        $request->merge(['emails' => array_values(array_filter(array_map(
            fn (mixed $email): string => strtolower(trim((string) $email)),
            (array) $request->input('emails', []),
        )))]);

        $validated = $request->validate([
            'emails' => ['present', 'array', 'max:'.NotificationRecipient::MAX],
            'emails.*' => ['required', 'email', 'max:150', 'distinct'],
        ], [
            ...ValidationMessages::FRENCH,
            'emails.max' => NotificationRecipient::MAX.' adresses au maximum.',
            'emails.*.email' => 'Cette adresse e-mail n\'est pas valide.',
            'emails.*.distinct' => 'Cette adresse est écrite deux fois.',
        ]);

        DB::transaction(function () use ($validated): void {
            NotificationRecipient::query()->delete();
            foreach ($validated['emails'] as $email) {
                NotificationRecipient::query()->create(['email' => $email]);
            }
        });

        return response()->json(['message' => 'Adresses enregistrées.', ...$this->recipientList()]);
    }

    /** Envoie un e-mail d'essai à chaque adresse qui reçoit les notifications. */
    public function test(Request $request): JsonResponse
    {
        $addresses = NotificationRecipient::addresses();
        abort_if($addresses === [], 422, 'Aucune adresse ne reçoit les notifications.');

        $failed = [];
        foreach ($addresses as $address) {
            try {
                Mail::to($address)->send(new NotificationTestMail((string) $request->user()->name));
            } catch (Throwable $exception) {
                Log::error('E-mail d\'essai des notifications : échec vers une adresse : '.$exception->getMessage());
                $failed[] = $address;
            }
        }

        abort_if($failed !== [], 422, 'L\'e-mail n\'a pas pu partir vers : '.implode(', ', $failed).'. Vérifiez l\'adresse, ou réessayez plus tard.');

        return response()->json(['message' => count($addresses) > 1
            ? 'E-mail d\'essai envoyé aux '.count($addresses).' adresses : regardez leurs boîtes de réception (et les indésirables).'
            : 'E-mail d\'essai envoyé : regardez la boîte de réception (et les indésirables).']);
    }

    /**
     * @return array{emails: list<string>, default_address: string|null, max: int}
     */
    private function recipientList(): array
    {
        return [
            'emails' => NotificationRecipient::query()->orderBy('id')->pluck('email')->all(),
            // L'adresse officielle, utilisée quand aucune n'est choisie (MAIL_TO_ADDRESS). Celle qui envoie les e-mails
            // (MAIL_FROM_ADDRESS) est technique : l'admin ne la montre jamais.
            'default_address' => config('mail.to.address') ?: null,
            'max' => NotificationRecipient::MAX,
        ];
    }

    /**
     * @return array{id: int, type: string, title: string, body: string|null, link: string|null, read: bool, created_at: string}
     */
    private function item(AdminNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title' => $notification->title,
            'body' => $notification->body,
            'link' => $notification->link,
            'read' => $notification->read_at !== null,
            'created_at' => $notification->created_at->toIso8601String(),
        ];
    }
}
