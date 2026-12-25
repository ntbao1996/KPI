using System.ComponentModel.DataAnnotations;
using Microsoft.EntityFrameworkCore;
using Microsoft.EntityFrameworkCore.Design;

namespace ChamCong.Web.Data;

/// Một máy chấm công đã khai báo.
public class Device
{
    public int Id { get; set; }
    [Required, MaxLength(100)] public string Name { get; set; } = "";
    /// Khóa của driver, xem IDeviceDriver.Key.
    [Required, MaxLength(30)] public string Driver { get; set; } = "zk";
    [Required, MaxLength(255)] public string Host { get; set; } = "";
    [Range(1, 65535)] public int Port { get; set; } = 4370;
    [Range(1, 255)] public int MachineNumber { get; set; } = 1;
    /// Mật khẩu kết nối (comm key) đặt trên máy, 0 là không có.
    [Range(0, int.MaxValue)] public int CommPassword { get; set; }
    public bool Enabled { get; set; } = true;
    [MaxLength(100)] public string? SerialNumber { get; set; }
    public DateTime? LastSyncAt { get; set; }
    [MaxLength(500)] public string? LastError { get; set; }
}

public class Employee
{
    public int Id { get; set; }
    /// Mã chấm công trên máy. Cùng mã ở nhiều máy được coi là cùng một người.
    [Required, MaxLength(50)] public string Code { get; set; } = "";
    [MaxLength(150)] public string Name { get; set; } = "";
    [MaxLength(100)] public string? Department { get; set; }
}

/// Một lần chấm công, giữ nguyên như máy ghi nhận.
public class Punch
{
    public long Id { get; set; }
    public int DeviceId { get; set; }
    public Device Device { get; set; } = null!;
    [MaxLength(50)] public string Code { get; set; } = "";
    /// Giờ địa phương trên máy chấm công.
    public DateTime Time { get; set; }
    public int VerifyMode { get; set; }
    public int InOutMode { get; set; }
    public int WorkCode { get; set; }
}

public class AppDb(DbContextOptions<AppDb> options) : DbContext(options)
{
    public DbSet<Device> Devices => Set<Device>();
    public DbSet<Employee> Employees => Set<Employee>();
    public DbSet<Punch> Punches => Set<Punch>();

    protected override void OnModelCreating(ModelBuilder b)
    {
        b.Entity<Employee>().HasIndex(e => e.Code).IsUnique();
        b.Entity<Punch>(p =>
        {
            p.Property(x => x.Time).HasColumnType("datetime");
            // Tải lại bao nhiêu lần cũng không sinh dòng trùng.
            p.HasIndex(x => new { x.DeviceId, x.Code, x.Time }).IsUnique();
            p.HasIndex(x => x.Time);
            p.HasOne(x => x.Device).WithMany().OnDelete(DeleteBehavior.Restrict);
        });
    }
}

/// Chỉ dùng cho lệnh "dotnet ef migrations", không cần kết nối MySQL.
public class AppDbDesignFactory : IDesignTimeDbContextFactory<AppDb>
{
    public AppDb CreateDbContext(string[] args) => new(new DbContextOptionsBuilder<AppDb>()
        .UseMySql("Server=localhost;Database=chamcong", new MySqlServerVersion(new Version(8, 0, 0))).Options);
}
