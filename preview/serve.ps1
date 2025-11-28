param(
  [int]$Port = 8015
)

$prefix = "http://localhost:$Port/"
$listener = New-Object System.Net.HttpListener
$listener.Prefixes.Add($prefix)
$listener.Start()
Write-Host "Serving preview at $prefix"

$root = Split-Path -Parent $MyInvocation.MyCommand.Path

while ($true) {
  $context = $listener.GetContext()
  $req = $context.Request
  $resp = $context.Response
  $path = $req.Url.AbsolutePath.TrimStart('/')
  if ([string]::IsNullOrEmpty($path)) { $path = 'index.html' }
  $full = Join-Path $root $path

  if (Test-Path $full) {
    $bytes = [System.IO.File]::ReadAllBytes($full)
    if ($full.EndsWith('.html')) { $resp.ContentType = 'text/html' }
    elseif ($full.EndsWith('.css')) { $resp.ContentType = 'text/css' }
    elseif ($full.EndsWith('.js')) { $resp.ContentType = 'application/javascript' }
    elseif ($full.EndsWith('.png')) { $resp.ContentType = 'image/png' }
    elseif ($full.EndsWith('.jpg') -or $full.EndsWith('.jpeg')) { $resp.ContentType = 'image/jpeg' }
    else { $resp.ContentType = 'application/octet-stream' }
    $resp.OutputStream.Write($bytes, 0, $bytes.Length)
  } else {
    $resp.StatusCode = 404
    $writer = New-Object System.IO.StreamWriter($resp.OutputStream)
    $writer.Write("Not found")
    $writer.Flush()
  }
  $resp.Close()
}