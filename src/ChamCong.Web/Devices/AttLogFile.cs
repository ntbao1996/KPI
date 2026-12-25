using System.Globalization;

namespace ChamCong.Web.Devices;

/// Đọc file attlog.dat chép từ máy bằng USB. Mỗi dòng cách nhau bằng tab:
/// mã, giờ, số máy, trạng thái vào/ra, kiểu xác thực, mã công việc.
/// Các cột sau cột giờ có thể khác nhau theo đời máy.
public static class AttLogFile
{
    public static DeviceData Parse(TextReader reader)
    {
        var logs = new List<DeviceLog>();
        var invalid = 0;
        while (reader.ReadLine() is { } line)
        {
            if (string.IsNullOrWhiteSpace(line)) continue;
            var c = line.Split('\t');
            var code = c[0].Trim();
            if (c.Length < 2 || code.Length is 0 or > 50 ||
                !DateTime.TryParseExact(c[1].Trim(), "yyyy-MM-dd HH:mm:ss", CultureInfo.InvariantCulture, DateTimeStyles.None, out var time))
            {
                invalid++;
                continue;
            }
            logs.Add(new(code, time, Num(c, 4), Num(c, 3), Num(c, 5)));
        }
        return new DeviceData(null, [], logs, invalid);
    }

    static int Num(string[] c, int i) => i < c.Length && int.TryParse(c[i].Trim(), out var n) ? n : 0;
}
