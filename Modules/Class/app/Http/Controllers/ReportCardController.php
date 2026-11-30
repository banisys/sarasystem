<?php

namespace Modules\Class\Http\Controllers;

use App\Guardians\Guardians;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Class\Services\ReportCards;

/**
 * «کارنامه» in the user panel (ADR 0032): a learner's published report
 * cards in the current tenant, or (`?for=`) a ward's for their guardian
 * (ADR 0027), with a PDF of each.
 */
class ReportCardController extends Controller
{
    public function index(Request $request, ReportCards $cards): Response
    {
        $person = $this->person($request);

        return Inertia::render('Class::ReportCards', [
            'ward' => $person->is($request->user()) ? null : ['id' => $person->getKey(), 'name' => $person->name],
            'cards' => $cards->publishedFor($person, Tenant::current())->map(fn (array $item): array => [
                ...$cards->build($item['context'], $item['period']),
                'pdf_url' => route('class.report-cards.pdf', [
                    'periodId' => $item['period']->getKey(),
                    'classroomId' => $item['context']->classroomId,
                    'for' => $person->is($request->user()) ? null : $person->getKey(),
                ]),
            ]),
        ]);
    }

    public function pdf(Request $request, int $periodId, ReportCards $cards, ?int $classroomId = null): HttpResponse
    {
        $person = $this->person($request);
        $item = $cards->publishedFor($person, Tenant::current(), $periodId)
            ->first(fn (array $item): bool => $item['context']->classroomId === $classroomId);
        abort_if($item === null, 404);

        $card = $cards->build($item['context'], $item['period']);

        return response($cards->pdf($card), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$cards->fileName($card).'"',
        ]);
    }

    /**
     * Whose report cards: the user's, or a ward's in the current tenant.
     */
    private function person(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        if (! $request->filled('for')) {
            return $user;
        }

        return app(Guardians::class)->wardsIn($user, Tenant::current())->firstWhere('id', (int) $request->query('for')) ?? abort(404);
    }
}
