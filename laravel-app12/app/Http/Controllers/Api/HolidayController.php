<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Holiday;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HolidayController extends Controller
{
    public function index(Request $request)
    {
        $year = $request->query('year');
        $query = Holiday::query()->orderBy('holiday_date');

        if ($year) {
            $query->whereYear('holiday_date', (int) $year);
        }

        return response()->json([
            'holidays' => $query->get()->map(fn (Holiday $holiday) => $this->toPayload($holiday))->values(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canAdmin(), 403, '只有管理員可以維護國定假日');

        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'holiday_date')],
            'name' => ['required', 'string', 'max:80'],
            'type' => ['sometimes', Rule::in(['solar', 'lunar'])],
            'lunarMonth' => ['nullable', 'required_if:type,lunar', 'integer', 'between:1,12'],
            'lunarDay' => ['nullable', 'required_if:type,lunar', 'integer', 'between:1,30'],
            'isActive' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $type = $data['type'] ?? 'solar';
        $holiday = Holiday::create([
            'holiday_date' => $data['date'],
            'name' => $data['name'],
            'holiday_type' => $type,
            'lunar_month' => $type === 'lunar' ? $data['lunarMonth'] : null,
            'lunar_day' => $type === 'lunar' ? $data['lunarDay'] : null,
            'is_active' => $data['isActive'] ?? true,
            'note' => $data['note'] ?? null,
        ]);

        return response()->json($this->toPayload($holiday), 201);
    }

    public function update(Request $request, Holiday $holiday)
    {
        abort_unless($request->user()->canAdmin(), 403, '只有管理員可以維護國定假日');

        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays', 'holiday_date')->ignore($holiday->id)],
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in(['solar', 'lunar'])],
            'lunarMonth' => ['nullable', 'required_if:type,lunar', 'integer', 'between:1,12'],
            'lunarDay' => ['nullable', 'required_if:type,lunar', 'integer', 'between:1,30'],
            'isActive' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $holiday->update([
            'holiday_date' => $data['date'],
            'name' => $data['name'],
            'holiday_type' => $data['type'],
            'lunar_month' => $data['type'] === 'lunar' ? $data['lunarMonth'] : null,
            'lunar_day' => $data['type'] === 'lunar' ? $data['lunarDay'] : null,
            'is_active' => $data['isActive'],
            'note' => $data['note'] ?? null,
        ]);

        return response()->json($this->toPayload($holiday));
    }

    public function destroy(Request $request, Holiday $holiday)
    {
        abort_unless($request->user()->canAdmin(), 403, '只有管理員可以維護國定假日');

        $holiday->delete();

        return response()->json(['deleted' => true]);
    }

    private function toPayload(Holiday $holiday): array
    {
        return [
            'id' => $holiday->id,
            'date' => $holiday->holiday_date->toDateString(),
            'name' => $holiday->name,
            'type' => $holiday->holiday_type ?? 'solar',
            'lunarMonth' => $holiday->lunar_month,
            'lunarDay' => $holiday->lunar_day,
            'isActive' => $holiday->is_active,
            'note' => $holiday->note,
        ];
    }
}
