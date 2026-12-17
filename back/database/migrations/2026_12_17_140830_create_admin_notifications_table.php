<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les notifications de la cloche de l'admin, créées par le site lui-même (nouveau message, e-mail qui n'a pas pu partir).
     */
    public function up(): void
    {
        Schema::create('admin_notifications', function (Blueprint $table) {
            $table->id();
            // new_message | mail_failed
            $table->string('type', 30);
            $table->string('title', 200);
            $table->text('body')->nullable();
            // L'écran de l'admin ouvert au clic (« /messages/12 »).
            $table->string('link', 200)->nullable();
            // Le message dont parle la notification : le supprimer supprime aussi ses notifications.
            $table->foreignId('contact_message_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index('read_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notifications');
    }
};
