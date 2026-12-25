using ChamCong.Web.Data;
using ChamCong.Web.Devices;
using ChamCong.Web.Services;
using Microsoft.EntityFrameworkCore;

var builder = WebApplication.CreateBuilder(args);
// Chuỗi kết nối thật để ở file này, file không đưa lên Git.
builder.Configuration.AddJsonFile("appsettings.Local.json", optional: true)
    .AddEnvironmentVariables().AddCommandLine(args);

var cs = builder.Configuration.GetConnectionString("MySql");
if (string.IsNullOrWhiteSpace(cs))
    throw new InvalidOperationException("Chưa cấu hình ConnectionStrings:MySql, xem README.md.");
builder.Services.AddDbContext<AppDb>(o => o.UseMySql(cs, new MySqlServerVersion(new Version(8, 0, 0))));

builder.Services.AddSingleton<IDeviceDriver>(s => new BridgeDriver("zk", "ZKTeco / tương thích", s.GetRequiredService<IConfiguration>()));
builder.Services.AddSingleton<IDeviceDriver>(s => new BridgeDriver("fpclock", "FP_CLOCK", s.GetRequiredService<IConfiguration>()));
if (builder.Environment.IsDevelopment()) builder.Services.AddSingleton<IDeviceDriver, DemoDriver>();

builder.Services.AddScoped<SyncService>();
builder.Services.AddHostedService<AutoSync>();
builder.Services.AddRazorPages();

var app = builder.Build();
using (var scope = app.Services.CreateScope())
    scope.ServiceProvider.GetRequiredService<AppDb>().Database.Migrate();

app.UseStaticFiles();
app.MapRazorPages();
app.Run();
