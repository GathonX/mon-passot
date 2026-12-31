<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le dossier « Indésirables » : pourquoi un message y est rangé (voir SpamFilter::REASONS), ou null pour un message normal.
     * Les messages déjà reçus sans langue et avec un lien viennent de robots (la page Contact envoie toujours sa langue).
     */
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('spam_reason', 20)->nullable()->after('lang');
        });

        DB::table('contact_messages')
            ->whereNull('lang')
            ->where(fn (Builder $query): Builder => $query->where('message', 'like', '%http%')->orWhere('message', 'like', '%www.%'))
            ->update(['spam_reason' => 'no_page']);
    }

    /**
     * Les messages rangés dans « Indésirables » reviennent avec les autres.
     */
    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropColumn('spam_reason');
        });
    }
};
