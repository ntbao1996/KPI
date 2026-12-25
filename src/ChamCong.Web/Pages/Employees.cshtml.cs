using ChamCong.Web.Data;
using Microsoft.AspNetCore.Mvc;
using Microsoft.AspNetCore.Mvc.RazorPages;
using Microsoft.EntityFrameworkCore;

namespace ChamCong.Web.Pages;

public class EmployeesModel(AppDb db) : PageModel
{
    public List<Employee> Items { get; private set; } = [];

    public async Task OnGetAsync() => Items = await db.Employees.OrderBy(e => e.Code.Length).ThenBy(e => e.Code).ToListAsync();

    public async Task<IActionResult> OnPostAsync(int id, string? name, string? department)
    {
        var e = await db.Employees.FindAsync(id);
        if (e is null) return NotFound();
        name = name?.Trim() ?? "";
        department = department?.Trim();
        if (name.Length > 150 || department?.Length > 100) TempData["Error"] = "Tên hoặc phòng ban quá dài.";
        else
        {
            e.Name = name;
            e.Department = string.IsNullOrEmpty(department) ? null : department;
            await db.SaveChangesAsync();
            TempData["Ok"] = $"Đã lưu nhân viên {e.Code}.";
        }
        return RedirectToPage();
    }
}
