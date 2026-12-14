<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContactMessageRequest;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactMessageController extends Controller
{
    /**
     * Enregistre un message du formulaire de la page Contact, puis l'envoie par e-mail
     * à l'adresse de MAIL_TO_ADDRESS.
     */
    public function store(StoreContactMessageRequest $request): JsonResponse
    {
        if ($request->isFromRobot()) {
            // On répond comme si tout allait bien, pour ne pas renseigner le robot.
            return $this->sent();
        }

        $contactMessage = ContactMessage::create([
            ...$request->safe()->only(['name', 'email', 'subject', 'message']),
            'lang' => $request->visitorLanguage(),
        ]);

        $recipient = config('mail.to.address');

        if ($recipient) {
            try {
                Mail::to($recipient, config('mail.to.name'))->send(new ContactMessageReceived($contactMessage));
            } catch (Throwable $exception) {
                // Le message reste enregistré : il sera visible dans la messagerie de l'admin.
                Log::error('Formulaire de contact : échec de l\'envoi de l\'e-mail (message n°'.$contactMessage->id.') : '.$exception->getMessage());
            }
        } else {
            Log::warning('Formulaire de contact : MAIL_TO_ADDRESS n\'est pas renseigné, aucun e-mail envoyé (message n°'.$contactMessage->id.').');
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
