using System;
using System.Collections.Generic;
using System.Linq;
using System.Runtime.InteropServices;
using System.Windows.Forms;

namespace ChamCong.DeviceBridge
{
    /// Máy dùng FP_CLOCK.ocx. Đây là ActiveX nên cần một cửa sổ ẩn làm vật chứa.
    /// CHƯA thử với máy thật.
    static class DocMayFpClock
    {
        class Ocx : AxHost
        {
            public Ocx() : base("87733ee1-d095-442b-a200-6de90c5c8318") { }
        }

        public static Response Run(Request q)
        {
            using (var form = new Form())
            using (var host = new Ocx())
            {
                try
                {
                    host.BeginInit();
                    form.Controls.Add(host);
                    host.EndInit();
                    host.CreateControl();
                }
                catch (COMException e)
                {
                    throw new DeviceException("Không nạp được FP_CLOCK.ocx (đã đăng ký chưa?): " + e.Message);
                }
                dynamic fp = host.GetOcx() ?? throw new DeviceException("Không nạp được FP_CLOCK.ocx.");
                int m = q.MachineNumber;

                string ip = q.Host;
                fp.SetIPAddress(ref ip, q.Port, q.Password);
                if (!(bool)fp.OpenCommPort(m))
                    throw new DeviceException($"Không kết nối được {q.Host}:{q.Port} (mã lỗi {LastError(fp)}). Kiểm tra IP, cổng và mật khẩu kết nối.");
                try
                {
                    var r = new Response();
                    string serial = "";
                    if ((bool)fp.GetSerialNumber(m, ref serial)) r.Serial = Response.Clean(serial);
                    if (q.Action == "test") return r;

                    // Không đánh dấu "đã đọc" để MitaPro vẫn lấy được log mới.
                    fp.ReadMark = false;
                    if (!(bool)fp.ReadAllGLogData(m))
                        throw new DeviceException($"Không đọc được dữ liệu chấm công (mã lỗi {LastError(fp)}).");
                    int tm = 0, code = 0, em = 0, v = 0, io = 0, ev = 0, y = 0, mo = 0, d = 0, h = 0, mi = 0, s = 0;
                    while ((bool)fp.GetAllGLogDataWithSecond(m, ref tm, ref code, ref em, ref v, ref io, ref ev, ref y, ref mo, ref d, ref h, ref mi, ref s))
                        r.AddLog(code.ToString(), y, mo, d, h, mi, s, v, io, 0);

                    // Tên nhân viên chưa đọc ở đây; mã lấy từ log, tên sửa trên web.
                    r.Users = new List<UserRow>(r.Logs.Select(l => l.Code).Distinct().Select(c => new UserRow { Code = c, Name = "" }));
                    return r;
                }
                finally { fp.CloseCommPort(); }
            }
        }

        static int LastError(dynamic fp) { int e = 0; fp.GetLastError(ref e); return e; }
    }
}
