using ChamCong.Web.Data;

namespace ChamCong.Web.Devices;

/// Máy giả để phát triển khi không có máy thật. Chỉ bật ở môi trường Development.
public class DemoDriver : IDeviceDriver
{
    public string Key => "demo";
    public string Label => "Máy giả (demo)";

    public Task<string?> TestAsync(Device d, CancellationToken ct) => Task.FromResult<string?>("DEMO");

    public Task<DeviceData> ReadAsync(Device d, CancellationToken ct)
    {
        var users = Enumerable.Range(1, 5).Select(i => new DeviceUser(i.ToString(), $"Nhân viên {i}")).ToList();
        var logs = new List<DeviceLog>();
        for (var day = DateTime.Today.AddDays(-7); day < DateTime.Today; day = day.AddDays(1))
            foreach (var u in users)
            {
                var n = int.Parse(u.Code) * 3 + day.Day;
                logs.Add(new(u.Code, day.AddHours(7).AddMinutes(45 + n % 25), 1, 0, 0));
                logs.Add(new(u.Code, day.AddHours(17).AddMinutes(n % 40), 1, 1, 0));
            }
        return Task.FromResult(new DeviceData("DEMO", users, logs));
    }
}
