using System.Collections.Concurrent;
using ChamCong.Web.Data;
using ChamCong.Web.Devices;
using Microsoft.EntityFrameworkCore;

namespace ChamCong.Web.Services;

public record SyncResult(int Read, int Added, int NewEmployees, int Invalid)
{
    public override string ToString() =>
        $"Đọc {Read} lượt, thêm mới {Added}, nhân viên mới {NewEmployees}" + (Invalid > 0 ? $", bỏ qua {Invalid} dòng lỗi." : ".");
}

public class SyncService(AppDb db, IEnumerable<IDeviceDriver> drivers, ILogger<SyncService> log)
{
    // Mỗi máy chỉ một lượt kết nối tại một thời điểm.
    static readonly ConcurrentDictionary<int, SemaphoreSlim> Locks = new();
    // Ghi tuần tự để hai máy có chung nhân viên mới không thêm trùng.
    static readonly SemaphoreSlim SaveLock = new(1, 1);

    public IDeviceDriver DriverFor(Device d) =>
        drivers.FirstOrDefault(x => x.Key == d.Driver) ?? throw new DeviceException($"Không có driver '{d.Driver}'.");

    public Task<string?> TestAsync(Device d, CancellationToken ct) => Exclusive(d, () => DriverFor(d).TestAsync(d, ct));

    public Task<SyncResult> SyncAsync(Device d, CancellationToken ct) => Exclusive(d, async () =>
    {
        try
        {
            var data = await DriverFor(d).ReadAsync(d, ct);
            var result = await SaveAsync(d, data, ct);
            d.SerialNumber = data.Serial ?? d.SerialNumber;
            d.LastSyncAt = DateTime.Now;
            d.LastError = null;
            await db.SaveChangesAsync(ct);
            return result;
        }
        catch (DeviceException e)
        {
            log.LogWarning("Đồng bộ {Device} lỗi: {Error}", d.Name, e.Message);
            d.LastError = e.Message.Length > 500 ? e.Message[..500] : e.Message;
            await db.SaveChangesAsync(ct);
            throw;
        }
    });

    public async Task<SyncResult> SaveAsync(Device d, DeviceData data, CancellationToken ct)
    {
        await SaveLock.WaitAsync(ct);
        try
        {
            var employees = await db.Employees.ToDictionaryAsync(e => e.Code, StringComparer.OrdinalIgnoreCase, ct);
            var newEmployees = 0;
            foreach (var u in data.Users.Concat(data.Logs.Select(l => new DeviceUser(l.Code, ""))))
            {
                if (u.Code.Length == 0) continue;
                if (!employees.TryGetValue(u.Code, out var e))
                {
                    db.Employees.Add(employees[u.Code] = e = new Employee { Code = u.Code });
                    newEmployees++;
                }
                // Chỉ điền tên khi còn trống, không ghi đè tên đã sửa trên web.
                if (e.Name.Length == 0 && u.Name.Length > 0) e.Name = u.Name.Length > 150 ? u.Name[..150] : u.Name;
            }

            var added = 0;
            if (data.Logs.Count > 0)
            {
                DateTime min = data.Logs.Min(l => l.Time), max = data.Logs.Max(l => l.Time);
                var seen = (await db.Punches.Where(p => p.DeviceId == d.Id && p.Time >= min && p.Time <= max)
                        .Select(p => new { p.Code, p.Time }).ToListAsync(ct))
                    .Select(p => (p.Code.ToUpperInvariant(), p.Time)).ToHashSet();
                foreach (var l in data.Logs)
                {
                    if (!seen.Add((l.Code.ToUpperInvariant(), l.Time))) continue;
                    db.Punches.Add(new Punch { DeviceId = d.Id, Code = l.Code, Time = l.Time, VerifyMode = l.Verify, InOutMode = l.InOut, WorkCode = l.WorkCode });
                    added++;
                }
            }
            await db.SaveChangesAsync(ct);
            return new SyncResult(data.Logs.Count, added, newEmployees, data.InvalidLogs);
        }
        finally { SaveLock.Release(); }
    }

    static async Task<T> Exclusive<T>(Device d, Func<Task<T>> work)
    {
        var gate = Locks.GetOrAdd(d.Id, _ => new SemaphoreSlim(1, 1));
        if (!await gate.WaitAsync(0)) throw new DeviceException("Máy này đang được kết nối, thử lại sau.");
        try { return await work(); }
        finally { gate.Release(); }
    }
}

/// Tự tải định kỳ mọi máy đang bật. Đặt Sync:IntervalMinutes = 0 để tắt.
public class AutoSync(IServiceScopeFactory scopes, IConfiguration config, ILogger<AutoSync> log) : BackgroundService
{
    protected override async Task ExecuteAsync(CancellationToken ct)
    {
        var minutes = config.GetValue("Sync:IntervalMinutes", 15);
        if (minutes <= 0) return;
        using var timer = new PeriodicTimer(TimeSpan.FromMinutes(minutes));
        while (await timer.WaitForNextTickAsync(ct))
        {
            try
            {
                List<int> ids;
                using (var s = scopes.CreateScope())
                    ids = await s.ServiceProvider.GetRequiredService<AppDb>().Devices.Where(d => d.Enabled).Select(d => d.Id).ToListAsync(ct);
                foreach (var id in ids)
                {
                    using var s = scopes.CreateScope();
                    var device = await s.ServiceProvider.GetRequiredService<AppDb>().Devices.FindAsync([id], ct);
                    if (device is null) continue;
                    try { await s.ServiceProvider.GetRequiredService<SyncService>().SyncAsync(device, ct); }
                    catch (DeviceException) { /* đã ghi vào LastError hoặc máy đang bận */ }
                }
            }
            catch (Exception e) when (e is not OperationCanceledException) { log.LogError(e, "Tự đồng bộ lỗi"); }
        }
    }
}
