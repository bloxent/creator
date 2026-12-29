<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Times are seconds since 1970, so that no change to summer time moves the end of a share. */
return new class extends Migration
{
    public function up(): void
    {
        // Row 1: the settings. Row 2 is empty: whoever counts what runs holds it, so two starts never count at the same moment.
        Schema::create('creator_options', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->json('value');
        });
        DB::table('creator_options')->insert([['id' => 1, 'value' => '{}'], ['id' => 2, 'value' => '{}']]);

        Schema::create('creator_shares', function (Blueprint $table): void {
            $table->id();
            // person, role, new, all: the first of these that fits a person counts.
            $table->string('kind', 10);
            $table->unsignedBigInteger('of')->default(0);
            $table->unsignedInteger('position')->default(0);
            // An amount that is missing has no limit.
            $table->json('amounts');
            // The games of this share. Empty: every game.
            $table->json('games');
            $table->unsignedSmallInteger('days')->nullable();
            $table->unsignedBigInteger('ends_at')->nullable();
            $table->string('after', 10)->default('keep');
            $table->unsignedSmallInteger('delete_days')->nullable();
            $table->unsignedBigInteger('created_at');
            $table->unique(['kind', 'of']);
        });
        // Who was told what about the end of a share. Nothing is deleted without a line here.
        Schema::create('creator_told', function (Blueprint $table): void {
            $table->unsignedBigInteger('share_id');
            $table->unsignedInteger('user_id');
            $table->string('what', 10);
            $table->unsignedBigInteger('ends_at');
            $table->unsignedBigInteger('at');
            $table->primary(['share_id', 'user_id', 'what', 'ends_at']);
        });

        Schema::create('creator_games', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('egg_id');
            $table->string('name', 60);
            $table->string('text', 300)->default('');
            $table->string('group', 20)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('shown')->default(false);
            $table->string('picture', 40)->nullable();
            $table->string('scene', 20)->nullable();
            // Sizes, variables, images, ports, nodes and schedules, see Creator\Game.
            $table->json('rules');
            // Files of a copied server: where they lie, and how large they are.
            $table->json('files')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('created_at');
        });
        Schema::create('creator_pictures', function (Blueprint $table): void {
            $table->string('id', 40)->primary();
            $table->mediumText('data');
            $table->unsignedBigInteger('created_at');
        });

        Schema::create('creator_servers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('game_id')->nullable();
            $table->string('game', 60);
            $table->string('name', 60);
            $table->string('status', 12)->index();
            // No foreign key: the panel deletes its server first, and then this line learns it.
            $table->unsignedInteger('server_id')->nullable()->unique();
            $table->string('server_uuid', 36)->nullable()->index();
            $table->json('spec');
            $table->unsignedSmallInteger('ports')->default(1);
            $table->string('problem', 40)->nullable();
            $table->string('note', 300)->nullable();
            $table->unsignedTinyInteger('tries')->default(0);
            $table->unsignedBigInteger('try_at')->nullable();
            $table->string('press', 40);
            $table->unsignedBigInteger('created_at');
            $table->unsignedBigInteger('changed_at');
            $table->unique(['user_id', 'press']);
        });

        // Servers that run, or may start at this moment.
        Schema::create('creator_runs', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            $table->unsignedBigInteger('at');
            $table->boolean('seen')->default(false);
        });
        // One server goes off so that another can start.
        Schema::create('creator_moves', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id')->index();
            $table->unsignedInteger('user_id');
            $table->json('stop');
            $table->string('status', 10)->index();
            $table->string('problem', 40)->nullable();
            $table->unsignedBigInteger('created_at');
        });
    }

    public function down(): void
    {
        foreach (['moves', 'runs', 'servers', 'pictures', 'games', 'told', 'shares', 'options'] as $table) {
            Schema::dropIfExists("creator_$table");
        }
    }
};
