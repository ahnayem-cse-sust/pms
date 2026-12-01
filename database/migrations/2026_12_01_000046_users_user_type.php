<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            // management = can sign in (as before); staff_group_1 / staff_group_2 = record only, no login
            $t->string('user_type', 20)->default('management')->after('name')->index();
        });
        // Staff Group people have no sign-in, so email and password may be empty (unique email still allows many NULLs).
        Schema::table('users', function (Blueprint $t) {
            $t->string('email')->nullable()->change();
            $t->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('user_type'));
    }
};
