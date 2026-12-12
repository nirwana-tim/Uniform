<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Finance\EligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EligibilityController extends Controller
{
    public function __construct(
        protected EligibilityService $eligibilityService
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $search = $request->input('q', $request->input('search'));
        $periods = $this->eligibilityService->availablePeriods();
        $period = $request->filled('period')
            ? trim((string) $request->input('period'))
            : $this->eligibilityService->defaultPeriod();
        $students = $this->eligibilityService->search($search, $period);

        if ($request->ajax()) {
            $html = view('finance.eligibility._table', compact('students', 'search', 'period'))->render();
            $pagination = view('components.alpine-pagination', ['paginator' => $students])->render();

            return response()->json(compact('html', 'pagination'));
        }

        return view('finance.eligibility.index', compact('students', 'search', 'period', 'periods'));
    }

    public function toggle(Request $request, Student $student): RedirectResponse
    {
        $period = $request->input('period');
        $studentLevel = $request->input('student_level');
        $message = $this->eligibilityService->toggle(
            $student,
            $period,
            is_string($studentLevel) ? $studentLevel : null
        );

        return redirect()->back()->with('success', $message);
    }
}
