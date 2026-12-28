using System;
using System.Collections.Generic;
using System.Linq;
using System.Runtime.InteropServices;
using System.Windows.Forms;
using DISPPARAMS = System.Runtime.InteropServices.ComTypes.DISPPARAMS;

namespace ChamCong.DeviceBridge
{
    /// Máy dùng FP_CLOCK.ocx. Đây là ActiveX nên cần một cửa sổ ẩn làm vật chứa.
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

                    // Người đã xóa khỏi máy chỉ còn mã trong log. Không đọc được tên thì vẫn trả đủ lượt chấm.
                    Dictionary<string, string> names = ReadNames(fp, (IDispatchRaw)host.GetOcx(), m);
                    foreach (var c in r.Logs.Select(l => l.Code)) if (!names.ContainsKey(c)) names[c] = "";
                    r.Users = names.Select(n => new UserRow { Code = n.Key, Name = n.Value }).ToList();
                    return r;
                }
                finally { fp.CloseCommPort(); }
            }
        }

        static Dictionary<string, string> ReadNames(dynamic fp, IDispatchRaw raw, int m)
        {
            var names = new Dictionary<string, string>();
            if (!(bool)fp.ReadAllUserID(m)) return names;
            // Mỗi người có nhiều dòng (từng vân tay, thẻ, mật khẩu). Đọc hết danh sách rồi mới hỏi tên.
            var users = new Dictionary<int, int>();
            int id = 0, em = 0, backup = 0, privilege = 0, enable = 0;
            while ((bool)fp.GetAllUserID(m, ref id, ref em, ref backup, ref privilege, ref enable)) users[id] = em;
            foreach (var u in users) names[u.Key.ToString()] = Response.Clean(UserName(raw, m, u.Key, u.Value));
            return names;
        }

        [ComImport, Guid("00020400-0000-0000-C000-000000000046"), InterfaceType(ComInterfaceType.InterfaceIsIUnknown)]
        interface IDispatchRaw
        {
            void GetTypeInfoCount();
            void GetTypeInfo();
            void GetIDsOfNames();
            [PreserveSig] int Invoke(int id, ref Guid riid, int lcid, short flags, ref DISPPARAMS p, IntPtr result, IntPtr error, IntPtr badArg);
        }

        [DllImport("oleaut32.dll")] static extern int VariantClear(IntPtr p);

        /// Gọi GetUserName(DeviceKind, máy, mã, EMachine, ref VARIANT tên). Phải tự dựng tham số vì
        /// dynamic của .NET truyền tên thành ref BSTR, SDK báo sai kiểu.
        static string UserName(IDispatchRaw raw, int m, int id, int em)
        {
            const int GetUserName = 36, Size = 16;                 // số hiệu hàm trong SDK; cỡ VARIANT 32-bit
            const short VtI4 = 3, VtByRefVariant = 0x4000 | 12, Method = 1;
            IntPtr args = Marshal.AllocCoTaskMem(Size * 7), name = args + Size * 5, result = args + Size * 6;
            try
            {
                for (int i = 0; i < Size * 7; i++) Marshal.WriteByte(args, i, 0);
                Marshal.GetNativeVariantForObject("", name);
                Marshal.WriteInt16(args, VtByRefVariant);          // tham số xếp ngược, tên đứng đầu
                Marshal.WriteIntPtr(args + 8, name);
                int[] rest = { em, id, m, 0 };
                for (int i = 0; i < rest.Length; i++)
                {
                    Marshal.WriteInt16(args + Size * (i + 1), VtI4);
                    Marshal.WriteInt32(args + Size * (i + 1) + 8, rest[i]);
                }
                var p = new DISPPARAMS { rgvarg = args, cArgs = 5 };
                var none = Guid.Empty;
                bool ok = raw.Invoke(GetUserName, ref none, 0, Method, ref p, result, IntPtr.Zero, IntPtr.Zero) >= 0 && Marshal.ReadInt16(result + 8) != 0;
                return ok ? Marshal.GetObjectForNativeVariant(name) as string : "";
            }
            finally
            {
                VariantClear(name);
                Marshal.FreeCoTaskMem(args);
            }
        }

        static int LastError(dynamic fp) { int e = 0; fp.GetLastError(ref e); return e; }
    }
}
