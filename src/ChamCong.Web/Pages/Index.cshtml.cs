using System.Text;
using ChamCong.Web.Data;
using Microsoft.AspNetCore.Mvc;
using Microsoft.AspNetCore.Mvc.RazorPages;
using Microsoft.EntityFrameworkCore;

namespace ChamCong.Web.Pages;

public record PunchRow(DateTime Time, string Code, string Name, string? Department, string Device, int InOut, int Verify);

public class IndexModel(AppDb db) : PageModel
{
    public const int PageSize = 100;

    [BindProperty(SupportsGet = true)] public DateOnly? From { get; set; }
    [BindProperty(SupportsGet = true)] public DateOnly? To { get; set; }
    [BindProperty(SupportsGet = true)] public string? Q { get; set; }
    [BindProperty(SupportsGet = true)] public int P { get; set; } = 1;
    public List<PunchRow> Rows { get; private set; } = [];
    public int Total { get; private set; }

    public async Task OnGetAsync(CancellationToken ct)
    {
        var q = Query();
        Total = await q.CountAsync(ct);
        P = Math.Clamp(P, 1, Math.Max(1, (Total + PageSize - 1) / PageSize));
        Rows = await q.Skip((P - 1) * PageSize).Take(PageSize).ToListAsync(ct);
    }

    public async Task<IActionResult> OnGetCsvAsync(CancellationToken ct)
    {
        var sb = new StringBuilder("Ngày,Giờ,Mã,Tên,Phòng ban,Máy,Vào/ra,Xác thực\r\n");
        foreach (var r in await Query().ToListAsync(ct))
            sb.Append($"{r.Time:yyyy-MM-dd},{r.Time:HH:mm:ss},{Csv(r.Code)},{Csv(r.Name)},{Csv(r.Department)},{Csv(r.Device)},{r.InOut},{r.Verify}\r\n");
        // Có BOM để Excel đọc đúng tiếng Việt.
        return File(Encoding.UTF8.GetPreamble().Concat(Encoding.UTF8.GetBytes(sb.ToString())).ToArray(), "text/csv", $"chamcong_{From:yyyyMMdd}_{To:yyyyMMdd}.csv");
    }

    IQueryable<PunchRow> Query()
    {
        To ??= DateOnly.FromDateTime(DateTime.Today);
        From ??= To.Value.AddDays(-7);
        DateTime start = From.Value.ToDateTime(default), end = To.Value.AddDays(1).ToDateTime(default);
        var q = from p in db.Punches
                join e in db.Employees on p.Code equals e.Code
                where p.Time >= start && p.Time < end
                select new { p, e };
        if (!string.IsNullOrWhiteSpace(Q))
        {
            var s = Q.Trim();
            q = q.Where(x => x.e.Code == s || x.e.Name.Contains(s));
        }
        return q.OrderByDescending(x => x.p.Time).ThenByDescending(x => x.p.Id)
            .Select(x => new PunchRow(x.p.Time, x.e.Code, x.e.Name, x.e.Department, x.p.Device.Name, x.p.InOutMode, x.p.VerifyMode));
    }

    static string Csv(string? s)
    {
        s ??= "";
        // Chặn Excel hiểu tên thành công thức.
        if (s.Length > 0 && "=+-@\t\r".Contains(s[0])) s = "'" + s;
        return '"' + s.Replace("\"", "\"\"") + '"';
    }
}
