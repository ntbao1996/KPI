# Doc chu trong moi anh .png cua mot thu muc bang bo doc chu co san cua Windows, chay tai cho, khong gui anh di dau.
# Ket qua moi dong: ten file, x, y, rong, cao, chu (cach nhau bang tab). Ma thoat 3: may khong co bo doc chu.
param([Parameter(Mandatory)][string]$Folder)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Runtime.WindowsRuntime
[void][Windows.Media.Ocr.OcrEngine, Windows.Foundation, ContentType = WindowsRuntime]
[void][Windows.Graphics.Imaging.BitmapDecoder, Windows.Graphics, ContentType = WindowsRuntime]
$asTask = [System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' } | Select-Object -First 1
function Wait-Operation($Operation, $Type) {
  $task = $asTask.MakeGenericMethod($Type).Invoke($null, @($Operation))
  $task.Wait()
  $task.Result
}
$engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages()
if (-not $engine) {
  $language = [Windows.Media.Ocr.OcrEngine]::AvailableRecognizerLanguages | Select-Object -First 1
  if (-not $language) { exit 3 }
  $engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage($language)
}
$lines = foreach ($file in [IO.Directory]::GetFiles($Folder, '*.png')) {
  $stream = [IO.File]::OpenRead($file)
  try {
    $decoder = Wait-Operation ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync([System.IO.WindowsRuntimeStreamExtensions]::AsRandomAccessStream($stream))) ([Windows.Graphics.Imaging.BitmapDecoder])
    $bitmap = Wait-Operation ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
    $result = Wait-Operation ($engine.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])
  } finally { $stream.Dispose() }
  foreach ($line in $result.Lines) {
    foreach ($word in $line.Words) {
      $b = $word.BoundingRect
      '{0}{1}{2:0}{1}{3:0}{1}{4:0}{1}{5:0}{1}{6}' -f [IO.Path]::GetFileName($file), "`t", $b.X, $b.Y, $b.Width, $b.Height, $word.Text
    }
  }
}
[IO.File]::WriteAllLines((Join-Path $Folder 'chu.txt'), [string[]]@($lines), (New-Object Text.UTF8Encoding $false))
