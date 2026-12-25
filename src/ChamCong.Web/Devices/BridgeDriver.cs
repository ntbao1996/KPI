using System.Diagnostics;
using System.Text;
using System.Text.Json;
using ChamCong.Web.Data;

namespace ChamCong.Web.Devices;

/// Gọi SDK 32-bit của hãng qua ChamCong.DeviceBridge.exe, mỗi lần một tiến trình riêng.
public class BridgeDriver(string key, string label, IConfiguration config) : IDeviceDriver
{
    const string Marker = "@@RESULT ";

    public string Key => key;
    public string Label => label;

    public async Task<string?> TestAsync(Device d, CancellationToken ct) => (await RunAsync(d, "test", ct)).Serial;

    public async Task<DeviceData> ReadAsync(Device d, CancellationToken ct)
    {
        var r = await RunAsync(d, "read", ct);
        return new DeviceData(r.Serial,
            r.Users.Select(u => new DeviceUser(u.Code, u.Name)).ToList(),
            r.Logs.Select(l => new DeviceLog(l.Code, l.Time, l.Verify, l.InOut, l.WorkCode)).ToList(),
            r.InvalidLogs);
    }

    async Task<Response> RunAsync(Device d, string action, CancellationToken ct)
    {
        var exe = Path.Combine(AppContext.BaseDirectory, "ChamCong.DeviceBridge.exe");
        if (!File.Exists(exe)) throw new DeviceException("Thiếu ChamCong.DeviceBridge.exe cạnh ứng dụng web.");

        var seconds = config.GetValue(action == "test" ? "Devices:TestTimeoutSeconds" : "Devices:ReadTimeoutSeconds", action == "test" ? 30 : 300);
        using var timeout = CancellationTokenSource.CreateLinkedTokenSource(ct);
        timeout.CancelAfter(TimeSpan.FromSeconds(seconds));

        using var p = Process.Start(new ProcessStartInfo(exe)
        {
            UseShellExecute = false,
            CreateNoWindow = true,
            RedirectStandardInput = true,
            RedirectStandardOutput = true,
            StandardOutputEncoding = Encoding.UTF8,
        }) ?? throw new DeviceException("Không chạy được cầu nối SDK.");
        try
        {
            await p.StandardInput.WriteAsync(JsonSerializer.Serialize(new
            {
                Sdk = key, Action = action, d.Host, d.Port, d.MachineNumber, Password = d.CommPassword
            }));
            p.StandardInput.Close();
            var output = await p.StandardOutput.ReadToEndAsync(timeout.Token);
            await p.WaitForExitAsync(timeout.Token);

            var at = output.LastIndexOf(Marker, StringComparison.Ordinal);
            if (at < 0) throw new DeviceException($"Cầu nối SDK dừng bất thường (mã {p.ExitCode}).");
            var r = JsonSerializer.Deserialize<Response>(output[(at + Marker.Length)..])!;
            return r.Ok ? r : throw new DeviceException(r.Error ?? "Lỗi không rõ từ SDK.");
        }
        catch (OperationCanceledException) when (!ct.IsCancellationRequested)
        {
            throw new DeviceException($"Máy không phản hồi sau {seconds} giây.");
        }
        finally
        {
            if (!p.HasExited) p.Kill();
        }
    }

    record Response(bool Ok, string? Error, string? Serial, int InvalidLogs, List<User> Users, List<Log> Logs);
    record User(string Code, string Name);
    record Log(string Code, DateTime Time, int Verify, int InOut, int WorkCode);
}
