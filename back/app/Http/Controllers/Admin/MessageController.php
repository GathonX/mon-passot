<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\ContactMessage;
use App\Support\Admin\ValidationMessages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * La messagerie de l'admin : les messages du formulaire de la page Contact (ils sont aussi envoyés par e-mail).
 */
class MessageController extends Controller
{
    private const int PER_PAGE = 20;

    /**
     * Les messages, du plus récent au plus ancien : ?filtre=non-lus, ?recherche=..., ?page=2.
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filtre' => ['nullable', 'in:tous,non-lus'],
            'recherche' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ], ValidationMessages::FRENCH);

        $search = trim((string) ($validated['recherche'] ?? ''));
        $messages = ContactMessage::query()
            ->when(($validated['filtre'] ?? null) === 'non-lus', fn (Builder $query): Builder => $query->whereNull('read_at'))
            ->when($search !== '', fn (Builder $query): Builder => $query->where(function (Builder $query) use ($search): void {
                foreach (['name', 'email', 'subject', 'message'] as $column) {
                    $query->orWhere($column, 'like', "%{$search}%");
                }
            }))
            ->latest()
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'messages' => $messages->getCollection()->map(fn (ContactMessage $message): array => [
                ...$this->summary($message),
                'excerpt' => Str::limit(preg_replace('/\s+/u', ' ', $message->message) ?? '', 140),
            ]),
            'page' => $messages->currentPage(),
            'last_page' => $messages->lastPage(),
            'total' => $messages->total(),
            'unread' => $this->unreadCount(),
        ]);
    }

    /**
     * Le nombre de messages non lus (pastille du menu) et de notifications non lues (cloche).
     */
    public function unread(): JsonResponse
    {
        return response()->json([
            'unread' => $this->unreadCount(),
            'notifications' => AdminNotification::query()->whereNull('read_at')->count(),
        ]);
    }

    /**
     * Un message en entier ; l'ouvrir le marque comme lu.
     */
    public function show(int $id): JsonResponse
    {
        $message = $this->find($id);
        if ($message->read_at === null) {
            $message->forceFill(['read_at' => now()])->save();
        }
        AdminNotification::readFor($message);

        return response()->json(['message' => [...$this->summary($message), 'body' => $message->message], 'unread' => $this->unreadCount()]);
    }

    /**
     * Marque comme lu ou non lu : { read: false }.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $message = $this->find($id);
        $read = $request->validate(['read' => ['required', 'boolean']], ValidationMessages::FRENCH)['read'];
        $message->forceFill(['read_at' => $read ? ($message->read_at ?? now()) : null])->save();
        if ($read) {
            AdminNotification::readFor($message);
        }

        return response()->json([
            'notice' => $read ? 'Message marqué comme lu.' : 'Message marqué comme non lu.',
            'message' => $this->summary($message),
            'unread' => $this->unreadCount(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->find($id)->delete();

        return response()->json(['notice' => 'Message supprimé.', 'unread' => $this->unreadCount()]);
    }

    /**
     * @return array{id: int, name: string, email: string, subject: string, lang: string|null, read: bool, received_at: string}
     */
    private function summary(ContactMessage $message): array
    {
        return [
            'id' => $message->id,
            'name' => $message->name,
            'email' => $message->email,
            'subject' => $message->subject,
            'lang' => $message->lang,
            'read' => $message->read_at !== null,
            'received_at' => $message->created_at->toIso8601String(),
        ];
    }

    private function find(int $id): ContactMessage
    {
        return ContactMessage::query()->find($id) ?? abort(404, 'Ce message n\'existe plus : il a peut-être été supprimé.');
    }

    private function unreadCount(): int
    {
        return ContactMessage::query()->whereNull('read_at')->count();
    }
}
