using ChamCong.Web.Data;

namespace ChamCong.Web.Devices;

public record DeviceUser(string Code, string Name);
public record DeviceLog(string Code, DateTime Time, int Verify, int InOut, int WorkCode);
public record DeviceData(string? Serial, IReadOnlyList<DeviceUser> Users, IReadOnlyList<DeviceLog> Logs, int InvalidLogs = 0);

/// Lỗi có thông báo hiển thị được cho người dùng.
public class DeviceException(string message) : Exception(message);

/// Thêm loại máy mới: viết một lớp theo giao diện này rồi đăng ký trong Program.cs.
public interface IDeviceDriver
{
    string Key { get; }
    string Label { get; }
    /// Kết nối thử, trả về số serial nếu có.
    Task<string?> TestAsync(Device device, CancellationToken ct);
    /// Đọc toàn bộ nhân viên và log. Không được xóa hay sửa dữ liệu trên máy.
    Task<DeviceData> ReadAsync(Device device, CancellationToken ct);
}
