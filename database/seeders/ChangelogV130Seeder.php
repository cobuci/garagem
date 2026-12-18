<?php

namespace Database\Seeders;

use App\Models\Changelog;
use App\Models\ChangelogItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class ChangelogV130Seeder extends Seeder
{
    public function run(): void
    {
        Changelog::where('version', '1.3.0')->delete();

        $changelog = Changelog::create([
            'version'     => '1.3.0',
            'title'       => 'Agente de IA para o seu negócio',
            'released_at' => Carbon::now(),
        ]);

        $items = [
            [
                'title'       => 'Acesse o agente pelo menu lateral',
                'description' => 'Na versão web, abra Agente de IA no menu lateral para iniciar uma conversa sobre o seu negócio.',
                'image_path'  => 'changelog/agent-access.svg',
            ],
            [
                'title'       => 'Respostas sobre os dados da Garagem',
                'description' => 'Faça perguntas em linguagem natural sobre vendas, produtos, clientes e estoque. O agente consulta os dados do negócio para responder com contexto e não altera registros.',
            ],
            [
                'title'       => 'Relatórios personalizados em PDF',
                'description' => 'Na versão web, peça um relatório com o conteúdo que você precisa. O agente gera um PDF formatado com a identidade visual da Garagem e um link para download.',
            ],
        ];

        foreach ($items as $index => $item) {
            ChangelogItem::create([
                'changelog_id' => $changelog->id,
                'title'        => $item['title'],
                'description'  => $item['description'],
                'image_path'   => $item['image_path'] ?? null,
                'sort_order'   => $index,
            ]);
        }
    }
}
