using System;

namespace ChamCong.DeviceBridge
{
    /// Máy ZKTeco và các máy cùng nền tảng, qua zkemkeeper.
    /// Chỉ đọc: không xóa log, không khóa máy, không ghi gì lên máy.
    static class DocMayZk
    {
        public static Response Run(Request q)
        {
            if (q.Action != "test" && q.Action != "read") throw new DeviceException("Loại máy này chưa tạo mã từ web được.");
            var type = Type.GetTypeFromProgID("zkemkeeper.ZKEM")
                ?? throw new DeviceException("Chưa đăng ký zkemkeeper.dll (32-bit) trên máy này.");
            dynamic zk = Activator.CreateInstance(type);
            int m = q.MachineNumber;

            if (q.Password != 0) zk.SetCommPassword(q.Password);
            if (!(bool)zk.Connect_Net(q.Host, q.Port))
                throw new DeviceException($"Không kết nối được {q.Host}:{q.Port} (mã lỗi {LastError(zk)}). Kiểm tra IP, cổng và mật khẩu kết nối.");
            try
            {
                var r = new Response();
                string serial = "";
                if ((bool)zk.GetSerialNumber(m, ref serial)) r.Serial = Response.Clean(serial);
                if (q.Action == "test") return r;

                bool tft = (bool)zk.IsTFTMachine(m);
                ReadUsers(zk, m, tft, r);
                ReadLogs(zk, m, tft, r);
                return r;
            }
            finally { zk.Disconnect(); }
        }

        static void ReadUsers(dynamic zk, int m, bool tft, Response r)
        {
            if (!(bool)zk.ReadAllUserID(m)) { ThrowUnlessEmpty(zk, "đọc nhân viên"); return; }
            string name = "", pwd = ""; int priv = 0; bool enabled = false;
            if (tft)
            {
                string code = "";
                while ((bool)zk.SSR_GetAllUserInfo(m, ref code, ref name, ref pwd, ref priv, ref enabled))
                    r.Users.Add(new UserRow { Code = Response.Clean(code), Name = Response.Clean(name) });
            }
            else
            {
                int code = 0;
                while ((bool)zk.GetAllUserInfo(m, ref code, ref name, ref pwd, ref priv, ref enabled))
                    r.Users.Add(new UserRow { Code = code.ToString(), Name = Response.Clean(name) });
            }
        }

        static void ReadLogs(dynamic zk, int m, bool tft, Response r)
        {
            if (!(bool)zk.ReadGeneralLogData(m)) { ThrowUnlessEmpty(zk, "đọc dữ liệu chấm công"); return; }
            int v = 0, io = 0, y = 0, mo = 0, d = 0, h = 0, mi = 0, s = 0, wc = 0, reserved = 0;
            if (tft)
            {
                string code = "";
                while ((bool)zk.SSR_GetGeneralLogData(m, ref code, ref v, ref io, ref y, ref mo, ref d, ref h, ref mi, ref s, ref wc))
                    r.AddLog(code, y, mo, d, h, mi, s, v, io, wc);
            }
            else
            {
                int code = 0;
                while ((bool)zk.GetGeneralExtLogData(m, ref code, ref v, ref io, ref y, ref mo, ref d, ref h, ref mi, ref s, ref wc, ref reserved))
                    r.AddLog(code.ToString(), y, mo, d, h, mi, s, v, io, wc);
            }
        }

        // Mã 0 nghĩa là máy không có dữ liệu; mã khác là lỗi thật.
        static void ThrowUnlessEmpty(dynamic zk, string what)
        {
            int e = LastError(zk);
            if (e != 0) throw new DeviceException($"Không {what} được (mã lỗi {e}).");
        }

        static int LastError(dynamic zk) { int e = 0; zk.GetLastError(ref e); return e; }
    }
}
