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
                    if (q.Action == "codes")
                    {
                        ListCodes(fp, (IDispatchRaw)host.GetOcx(), m, q.Add, r);
                        return r;
                    }

                    if (q.Action == "add")
                    {
                        AddUsers(fp, (IDispatchRaw)host.GetOcx(), m, q.Add, r);
                        return r;
                    }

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

        class OnDevice { public int Id, EMachine, Fingers; public bool Admin; }

        /// Mọi người đang có trên máy. Mỗi người có nhiều dòng (từng vân tay, thẻ, mật khẩu) nên phải gộp lại.
        static Dictionary<int, OnDevice> ReadIds(dynamic fp, int m)
        {
            var users = new Dictionary<int, OnDevice>();
            if (!(bool)fp.ReadAllUserID(m)) return null;
            int id = 0, em = 0, backup = 0, privilege = 0, enable = 0;
            while ((bool)fp.GetAllUserID(m, ref id, ref em, ref backup, ref privilege, ref enable))
            {
                if (!users.TryGetValue(id, out var u)) users[id] = u = new OnDevice { Id = id };
                u.EMachine = em;
                if (backup >= 0 && backup <= 9) u.Fingers++;
                if (privilege > 0) u.Admin = true;
            }
            return users;
        }

        static Dictionary<string, string> ReadNames(dynamic fp, IDispatchRaw raw, int m)
        {
            Dictionary<int, OnDevice> users = ReadIds(fp, m) ?? new Dictionary<int, OnDevice>();
            return users.Values.ToDictionary(u => u.Id.ToString(), u => UserName(raw, m, u.Id, u.EMachine));
        }

        static Dictionary<int, OnDevice> MustReadIds(dynamic fp, int m)
        {
            return ReadIds(fp, m) ?? throw new DeviceException($"Không đọc được danh sách người trên máy (mã lỗi {LastError(fp)}).");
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

        static int CommonEMachine(Dictionary<int, OnDevice> users, int m)
        {
            return users.Count == 0 ? m : users.Values.GroupBy(u => u.EMachine).OrderByDescending(g => g.Count()).First().Key;
        }

        /// Người đang có trên máy, kèm các mã web biết mà máy chưa có trong danh sách: có tên là chờ lấy vân tay.
        static void ListCodes(dynamic fp, IDispatchRaw raw, int m, List<UserRow> known, Response r)
        {
            Dictionary<int, OnDevice> users = MustReadIds(fp, m);
            foreach (OnDevice u in users.Values)
                r.Users.Add(new UserRow { Code = u.Id.ToString(), Name = UserName(raw, m, u.Id, u.EMachine), Fingers = u.Fingers, Admin = u.Admin, Status = "ready" });
            int em = CommonEMachine(users, m);
            foreach (UserRow k in known)
            {
                if (!int.TryParse(k.Code, out int id) || users.ContainsKey(id)) continue;
                string name = UserName(raw, m, id, em);
                r.Users.Add(new UserRow { Code = k.Code, Name = name, Status = name == "" ? "missing" : "waiting" });
            }
        }

        /// Thêm người mới, chỉ gồm mã và tên. Mã đã có trên máy thì bỏ qua, không ghi đè.
        static void AddUsers(dynamic fp, IDispatchRaw raw, int m, List<UserRow> people, Response r)
        {
            Dictionary<int, OnDevice> before = MustReadIds(fp, m);
            int em = CommonEMachine(before, m);
            foreach (UserRow p in people)
            {
                if (!int.TryParse(p.Code, out int id) || id <= 0 || id.ToString() != p.Code) throw new DeviceException("Mã không hợp lệ: " + p.Code);
                // Mã đã có tên nhưng chưa lấy vân tay thì không nằm trong danh sách, nên phải hỏi cả tên.
                string old = UserName(raw, m, id, em), name = p.Name;
                var row = new UserRow { Code = p.Code, Name = old, Status = "exists" };
                r.Users.Add(row);
                if (before.ContainsKey(id)) continue;
                // Lần gửi trước bị ngắt giữa chừng: máy đã có đúng tên này thì coi như đã thêm.
                if (old == p.Name) { row.Status = "added"; continue; }
                if (old != "") continue;
                bool sent = NameCall(raw, SetUserName, m, id, em, ref name);
                // Đọc lại từ máy rồi mới coi là xong.
                row.Name = UserName(raw, m, id, em);
                row.Status = sent && row.Name != "" ? "added" : "failed";
            }
        }

        const int GetUserName = 36, SetUserName = 37;          // số hiệu hàm trong SDK

        static string UserName(IDispatchRaw raw, int m, int id, int em)
        {
            string name = "";
            return NameCall(raw, GetUserName, m, id, em, ref name) ? Response.Clean(name) : "";
        }

        /// Gọi Get/SetUserName(DeviceKind, máy, mã, EMachine, ref VARIANT tên). Phải tự dựng tham số vì
        /// dynamic của .NET truyền tên thành ref BSTR, SDK báo sai kiểu.
        static bool NameCall(IDispatchRaw raw, int function, int m, int id, int em, ref string text)
        {
            const int Size = 16;                                   // cỡ VARIANT 32-bit
            const short VtI4 = 3, VtByRefVariant = 0x4000 | 12, Method = 1;
            IntPtr args = Marshal.AllocCoTaskMem(Size * 7), name = args + Size * 5, result = args + Size * 6;
            try
            {
                for (int i = 0; i < Size * 7; i++) Marshal.WriteByte(args, i, 0);
                Marshal.GetNativeVariantForObject(text, name);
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
                bool ok = raw.Invoke(function, ref none, 0, Method, ref p, result, IntPtr.Zero, IntPtr.Zero) >= 0 && Marshal.ReadInt16(result + 8) != 0;
                if (ok) text = Marshal.GetObjectForNativeVariant(name) as string ?? "";
                return ok;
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
