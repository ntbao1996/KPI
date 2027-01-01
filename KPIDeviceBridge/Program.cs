using System;
using System.Collections.Generic;
using System.IO;
using System.Text;
using System.Web.Script.Serialization;

namespace ChamCong.DeviceBridge
{
    public class Request
    {
        public string Sdk { get; set; }        // "zk" | "fpclock"
        public string Action { get; set; }     // "test" | "read" | "codes" | "add"
        public string Host { get; set; }
        public int Port { get; set; }
        public int MachineNumber { get; set; }
        public int Password { get; set; }
        public List<UserRow> Add { get; set; } = new List<UserRow>();   // "add": người cần thêm; "codes": mã web đang có, để hỏi mã nào còn chờ vân tay
    }

    public class UserRow
    {
        public string Code { get; set; }
        public string Name { get; set; }
        public int Fingers { get; set; }
        public bool Admin { get; set; }
        public string Status { get; set; }     // "codes": "ready" | "waiting" | "missing"; "add": "added" | "exists" | "failed"
    }

    public class LogRow
    {
        public string Code { get; set; }
        public string Time { get; set; }       // yyyy-MM-ddTHH:mm:ss, giờ trên máy chấm công
        public int Verify { get; set; }
        public int InOut { get; set; }
        public int WorkCode { get; set; }
    }

    public class Response
    {
        public bool Ok { get; set; }
        public string Error { get; set; }
        public string Serial { get; set; }
        public int InvalidLogs { get; set; }
        public List<UserRow> Users { get; set; } = new List<UserRow>();
        public List<LogRow> Logs { get; set; } = new List<LogRow>();

        public void AddLog(string code, int y, int mo, int d, int h, int mi, int s, int verify, int inOut, int workCode)
        {
            code = Clean(code);
            DateTime time;
            try { time = new DateTime(y, mo, d, h, mi, s); }
            catch (ArgumentOutOfRangeException) { InvalidLogs++; return; }
            if (code.Length == 0 || y < 2000) { InvalidLogs++; return; }
            Logs.Add(new LogRow { Code = code, Time = time.ToString("s"), Verify = verify, InOut = inOut, WorkCode = workCode });
        }

        public static string Clean(string s)
        {
            if (s == null) return "";
            int nul = s.IndexOf('\0');
            return (nul >= 0 ? s.Substring(0, nul) : s).Trim();
        }
    }

    public class DeviceException : Exception { public DeviceException(string m) : base(m) { } }

    static class Program
    {
        // SDK có thể tự in ra stdout, nên dòng kết quả có tiền tố riêng.
        const string Marker = "@@RESULT ";

        [STAThread]
        static int Main()
        {
            var json = new JavaScriptSerializer { MaxJsonLength = int.MaxValue };
            Response res;
            try
            {
                // Yêu cầu đi qua stdin để mật khẩu máy không lộ trên dòng lệnh.
                var req = json.Deserialize<Request>(Console.In.ReadToEnd());
                switch (req.Sdk)
                {
                    case "zk": res = DocMayZk.Run(req); break;
                    case "fpclock": res = DocMayFpClock.Run(req); break;
                    default: throw new DeviceException("SDK không hỗ trợ: " + req.Sdk);
                }
                res.Ok = true;
            }
            catch (DeviceException e) { res = new Response { Error = e.Message }; }
            catch (Exception e) { res = new Response { Error = "Lỗi SDK: " + e.GetType().Name + ": " + e.Message }; }

            using (var o = new StreamWriter(Console.OpenStandardOutput(), new UTF8Encoding(false)))
                o.WriteLine("\n" + Marker + json.Serialize(res));
            return res.Ok ? 0 : 1;
        }
    }
}
