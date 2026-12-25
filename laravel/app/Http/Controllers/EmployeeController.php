<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\Request;

class EmployeeController extends Controller
{
    public function index()
    {
        return view('employees', ['employees' => Employee::orderByRaw('length(code)')->orderBy('code')->get()]);
    }

    public function update(Request $request, Employee $employee)
    {
        $data = $request->validate(['name' => 'nullable|string|max:150', 'department' => 'nullable|string|max:100']);
        $employee->update(['name' => $data['name'] ?? '', 'department' => $data['department'] ?? null]);

        return back()->with('ok', "Đã lưu nhân viên {$employee->code}.");
    }
}
