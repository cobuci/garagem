<?php

use App\Models\Changelog;
use Database\Seeders\ChangelogV130Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds the AI agent release notes idempotently', function () {
    $this->seed(ChangelogV130Seeder::class);
    $this->seed(ChangelogV130Seeder::class);

    $changelog = Changelog::query()->where('version', '1.3.0')->firstOrFail();
    $accessItem = $changelog->items()->where('title', 'Acesse o agente pelo menu lateral')->firstOrFail();

    expect($changelog->title)->toBe('Agente de IA para o seu negócio')
        ->and($changelog->items()->count())->toBe(3)
        ->and($accessItem->image_path)->toBe('changelog/agent-access.svg');

    $this->assertDatabaseHas('changelogs', ['version' => '1.3.0']);
    expect(file_exists(storage_path('app/public/' . $accessItem->image_path)))->toBeTrue();
});
