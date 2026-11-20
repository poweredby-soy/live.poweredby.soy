<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('streams', function (Blueprint $table) {
            // Lifetime views of the video: live viewers plus replay views.
            $table->unsignedBigInteger('total_views')->nullable()->after('peak_viewers');
            $table->timestamp('views_checked_at')->nullable()->after('total_views');
        });
    }

    public function down(): void
    {
        Schema::table('streams', function (Blueprint $table) {
            $table->dropColumn(['total_views', 'views_checked_at']);
        });
    }
};
