using ChamCong.Web.Data;
using ChamCong.Web.Devices;
using ChamCong.Web.Services;
using Microsoft.AspNetCore.Mvc;
using Microsoft.AspNetCore.Mvc.RazorPages;
using Microsoft.EntityFrameworkCore;

namespace ChamCong.Web.Pages;

public class DeviceForm
{
    public int Id { get; set; }
    public string Name { get; set; } = "";
    public string Driver { get; set; } = "zk";
    public string Host { get; set; } = "";
    public int Port { get; set; } = 4370;
    public int MachineNumber { get; set; } = 1;
    /// Để trống khi sửa nghĩa là giữ mật khẩu cũ.
    public int? CommPassword { get; set; }
    public bool Enabled { get; set; } = true;
}

public class DevicesModel(AppDb db, SyncService sync, IEnumerable<IDeviceDriver> drivers) : PageModel
{
    public List<Device> Items { get; private set; } = [];
    public List<IDeviceDriver> Drivers { get; } = drivers.ToList();
    [BindProperty] public DeviceForm Form { get; set; } = new();

    public async Task OnGetAsync(int? edit)
    {
        await LoadAsync();
        if (Items.FirstOrDefault(d => d.Id == edit) is { } d)
            Form = new() { Id = d.Id, Name = d.Name, Driver = d.Driver, Host = d.Host, Port = d.Port, MachineNumber = d.MachineNumber, Enabled = d.Enabled };
    }

    async Task LoadAsync() => Items = await db.Devices.OrderBy(d => d.Name).ToListAsync();

    public async Task<IActionResult> OnPostSaveAsync()
    {
        var d = Form.Id == 0 ? new Device() : await db.Devices.FindAsync(Form.Id);
        if (d is null) return NotFound();
        d.Name = Form.Name?.Trim() ?? "";
        d.Driver = Form.Driver;
        d.Host = Form.Host?.Trim() ?? "";
        d.Port = Form.Port;
        d.MachineNumber = Form.MachineNumber;
        d.CommPassword = Form.CommPassword ?? d.CommPassword;
        d.Enabled = Form.Enabled;
        if (Drivers.All(x => x.Key != d.Driver)) ModelState.AddModelError("", "Loại máy không hợp lệ.");
        TryValidateModel(d);
        if (!ModelState.IsValid)
        {
            db.ChangeTracker.Clear();
            await LoadAsync();
            return Page();
        }
        if (d.Id == 0) db.Devices.Add(d);
        await db.SaveChangesAsync();
        TempData["Ok"] = $"Đã lưu máy {d.Name}.";
        return RedirectToPage();
    }

    public Task<IActionResult> OnPostTestAsync(int id, CancellationToken ct) => RunAsync(id, async d =>
        await sync.TestAsync(d, ct) is { Length: > 0 } serial ? $"{d.Name}: kết nối được, serial {serial}." : $"{d.Name}: kết nối được.");

    public Task<IActionResult> OnPostSyncAsync(int id, CancellationToken ct) => RunAsync(id, async d => $"{d.Name}: {await sync.SyncAsync(d, ct)}");

    public Task<IActionResult> OnPostImportAsync(int id, IFormFile? file, CancellationToken ct) => RunAsync(id, async d =>
    {
        if (file is null || file.Length == 0) throw new DeviceException("Chưa chọn file hoặc file rỗng.");
        using var reader = new StreamReader(file.OpenReadStream());
        return $"{d.Name}: {await sync.SaveAsync(d, AttLogFile.Parse(reader), ct)}";
    });

    async Task<IActionResult> RunAsync(int id, Func<Device, Task<string>> work)
    {
        var d = await db.Devices.FindAsync(id);
        if (d is null) return NotFound();
        try { TempData["Ok"] = await work(d); }
        catch (DeviceException e) { TempData["Error"] = $"{d.Name}: {e.Message}"; }
        return RedirectToPage();
    }
}
