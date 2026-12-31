<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContactMessageRequest;
use App\Mail\ContactMessageReceived;
use App\Models\AdminNotification;
use App\Models\ContactMessage;
use App\Models\NotificationRecipient;
use App\Support\SpamFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactMessageController extends Controller
{
    /**
     * Enregistre un message du formulaire de la page Contact, le signale dans la cloche de l'admin, puis l'envoie par
     * e-mail aux adresses choisies dans l'admin (« Notifications »), sinon à celle de MAIL_TO_ADDRESS. Un message suspect
     * est seulement gardé dans le dossier « Indésirables ».
     */
    public function store(StoreContactMessageRequest $request): JsonResponse
    {
        $contactMessage = ContactMessage::create([
            ...$request->safe()->only(['name', 'email', 'subject', 'message']),
            'lang' => $request->visitorLanguage(),
            'spam_reason' => SpamFilter::reason($request),
        ]);

        if ($contactMessage->isSpam()) {
            // On répond comme si tout allait bien, pour ne pas renseigner le robot.
            return $this->sent();
        }

        AdminNotification::notifyNewMessage($contactMessage);

        $addresses = NotificationRecipient::addresses();
        if ($addresses === []) {
            Log::warning('Formulaire de contact : aucune adresse de notification ni MAIL_TO_ADDRESS, aucun e-mail envoyé (message n°'.$contactMessage->id.').');
        }

        // Un e-mail par adresse : une adresse refusée n'empêche pas les autres de recevoir le message.
        $failed = [];
        foreach ($addresses as $address) {
            try {
                Mail::to($address)->send(new ContactMessageReceived($contactMessage));
            } catch (Throwable $exception) {
                // Le message reste enregistré : il est visible dans la messagerie de l'admin.
                Log::error('Formulaire de contact : échec de l\'envoi de l\'e-mail (message n°'.$contactMessage->id.') : '.$exception->getMessage());
                $failed[] = $address;
            }
        }
        if ($failed !== []) {
            AdminNotification::notifyMailFailed($contactMessage, $failed);
        }

        return $this->sent();
    }

    private function sent(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'code' => 'sent',
            'message' => 'Message envoyé avec succès.',
        ], 201);
    }
}
