<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->string('gender', 1)->nullable();
            $table->date('marriage_anniversary')->nullable();
            $table->boolean('baptized')->default(false);
            $table->date('baptism_date')->nullable();
            $table->string('basic_school_status')->nullable();

            // Plusieurs personnes d'une même famille peuvent partager le même
            // téléphone ou la même adresse email : ces colonnes ne sont plus
            // uniques. Le handle KingsChat reste unique (un compte par personne).
            $table->dropUnique(['email']);
            $table->dropUnique(['phone']);
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table): void {
            $table->dropColumn([
                'gender',
                'marriage_anniversary',
                'baptized',
                'baptism_date',
                'basic_school_status',
            ]);

            $table->unique('email');
            $table->unique('phone');
        });
    }
};
