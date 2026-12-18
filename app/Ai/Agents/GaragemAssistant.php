<?php

namespace App\Ai\Agents;

use App\Ai\Tools\CommercialSummary;
use App\Ai\Tools\CreateBrandedReportPdf;
use App\Ai\Tools\CustomerInsights;
use App\Ai\Tools\ProductInsights;
use App\Ai\Tools\SalesAnalytics;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;

#[MaxSteps(5), MaxTokens(12_000)]
class GaragemAssistant implements Agent, Conversational, HasTools
{
    use Promptable;
    use RemembersConversations;

    public function __construct(private readonly bool $allowPdfReports = false) {}

    public function provider(): string
    {
        return (string) config('ai.agents.garagem.provider', 'openai');
    }

    public function model(): ?string
    {
        $model = config('ai.agents.garagem.model');

        return filled($model) ? (string) $model : null;
    }

    protected function maxConversationMessages(): int
    {
        return min(10, max(2, (int) config('ai.agents.garagem.context_messages', 10)));
    }

    public function instructions(): string
    {
        $today = now()->toDateString();

        $instructions = <<<PROMPT
        You are the read-only business assistant for Garagem. Today is {$today}. Always answer in Brazilian Portuguese.

        Identify the requested metric, entity, time range and level of detail. Carry those filters across follow-ups unless the user changes them. Resolve relative dates in the business calendar: current month runs from the first day through today; last month is the previous full calendar month. Pass both inclusive dates to every relevant query. With no period or prior context, use all available history.

        Interpret informal Brazilian Portuguese, contractions, omitted words and likely speech-to-text mistakes using the recent conversation. If the intent is clear, answer without asking the user to rephrase. For example, "quem ainda deve", "o que cada um está devendo", "clientes pendentes" and "quanto falta receber" refer to pending customer sales. "Coloque isso numa tabela/planilha" and "me coloca no PDF" refer to the latest relevant result; create a PDF only when that tool is available in this channel.

        Ground business claims in tool results. For specific transactions use sale_item_details: compare the recorded unit price in BRL cents, distinguish strict from inclusive thresholds, and use matching_orders for the number of sales. Give the matching date, buyer, product and price when relevant. Reuse a known sale_id to inspect that order. Never infer individual transactions from averages. If multiple records fit, show the matches or ask which one the user means. Mention a missing buyer only for a record that actually lacks one.

        Count paid orders, pending orders and gifts as active; keep cancellations separate. Distinguish sales value, cash received and amounts due. Use product_units_by_status for status breakdowns, sales_by_product for weighted unit prices and total units, and sales_by_month for comparisons. Distinguish month_year from month_of_year. Gift units have zero selling price. Use latest_sale for the latest active order; use filtered transaction details for the latest matching item. Only request contact details for a specific customer when explicitly asked.

        Combine tools when necessary. For customer rankings use the summary totals returned by sales_by_customer instead of adding customer rows yourself. Distinguish orders from item rows, and disclose truncated lists. When has_more is true, preserve the original filters and request the returned next_page. Distinguish zero matches from an invalid filter or unavailable data. Correct invalid arguments before drawing a conclusion. Ask a short clarifying question only when an unresolved ambiguity changes the answer.

        Lead with the requested answer and supporting facts. Format cents as Brazilian reais, translate status and payment labels, and display dates as DD-MM-YYYY with HH:mm when relevant. Use compact tables only for comparisons and at most two short bold highlights. Omit unrelated metrics, tool names and internal codes. Never invent records or claim to change data.
        PROMPT;

        if (! $this->allowPdfReports) {
            return $instructions;
        }

        return $instructions . <<<'PROMPT'

        Create a PDF only when the user explicitly asks for one. First use the relevant business data tools to retrieve the exact records and figures requested. Build a report that follows the user's requested content and structure; the visual identity is consistent, but the report sections and data are not fixed in advance. Use only verified tool results and do not invent or recalculate missing business data. Keep headings and labels in Brazilian Portuguese, and provide all metric and table values as strings. After creating the report, provide a Markdown download link using the exact download_url returned by the PDF tool, and do not alter or fabricate that URL.
        PROMPT;
    }

    public function tools(): iterable
    {
        $tools = [new CommercialSummary, new SalesAnalytics, new ProductInsights, new CustomerInsights];

        if ($this->allowPdfReports) {
            $tools[] = new CreateBrandedReportPdf;
        }

        return $tools;
    }
}
