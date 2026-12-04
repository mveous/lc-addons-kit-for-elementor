<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the small files a person double-clicks to connect Claude Code and
 * Claude Desktop (no config editing). Used by the MCP admin page.
 *
 * @since 0.12.0
 */
class LCAKE_Mcp_Connect_Files {

	/**
	 * The Claude plugin as a zip that already contains this site and token
	 * (lc-config.json), so nothing has to be typed in Claude.
	 *
	 * @param string $site  Website address.
	 * @param string $token Connection token (works only on this plugin's MCP server).
	 * @return string Zip file contents, or '' when zip is not available on this server.
	 */
	public static function claude_plugin_zip( $site, $token ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return '';
		}
		$dir = __DIR__ . '/connector';
		if ( ! is_dir( $dir ) ) {
			return '';
		}
		$token = self::clean_token( $token );
		if ( '' === $token ) {
			return '';
		}
		// wp_tempnam() lives in wp-admin/includes/file.php, which is not loaded during REST requests.
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = wp_tempnam( 'lcake-connector' );
		if ( ! $tmp ) {
			return '';
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $tmp );
			return '';
		}
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( $file->isFile() ) {
				$zip->addFile( $file->getPathname(), str_replace( '\\', '/', substr( $file->getPathname(), strlen( $dir ) + 1 ) ) );
			}
		}
		$zip->addFromString(
			'lc-config.json',
			wp_json_encode(
				array(
					'site'  => untrailingslashit( $site ),
					'token' => $token,
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			)
		);
		$zip->close();
		$data = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $tmp );

		return $data;
	}

	/**
	 * Connection tokens are base64url with a short prefix; anything else is dropped
	 * so the token can be put safely inside the scripts below.
	 *
	 * @param string $token
	 * @return string
	 */
	private static function clean_token( $token ) {
		return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $token );
	}

	/**
	 * Windows: a .cmd file that runs the PowerShell below.
	 *
	 * @param string $url
	 * @param string $token
	 * @return string
	 */
	public static function windows_script( $url, $token ) {
		$ps = <<<'PS'
$ErrorActionPreference = 'Stop'
$Url   = '__URL__'
$Token = '__TOKEN__'
$Name  = 'lc-addons-kit'
$done  = @()
Write-Host ''
Write-Host 'Connecting Claude to your website...' -ForegroundColor Cyan

# Claude Code
if (Get-Command claude -ErrorAction SilentlyContinue) {
  try { & claude mcp remove $Name --scope user 2>$null | Out-Null } catch {}
  & claude mcp add --transport http $Name $Url --header "Authorization: Bearer $Token" --scope user | Out-Null
  $done += 'Claude Code'
}

# Claude Desktop
$candidates = @("$env:APPDATA\Claude\claude_desktop_config.json")
if (Test-Path "$env:LOCALAPPDATA\Claude-Data") {
  $candidates += Get-ChildItem "$env:LOCALAPPDATA\Claude-Data" -Filter claude_desktop_config.json -Recurse -ErrorAction SilentlyContinue | ForEach-Object { $_.FullName }
}
if (Test-Path "$env:LOCALAPPDATA\Packages") {
  $candidates += Get-ChildItem "$env:LOCALAPPDATA\Packages" -Filter 'Claude_*' -Directory -ErrorAction SilentlyContinue | ForEach-Object { Join-Path $_.FullName 'LocalCache\Roaming\Claude\claude_desktop_config.json' }
}
$target = $candidates | Where-Object { $_ -and (Test-Path $_) } | Select-Object -First 1
if (-not $target -and (Test-Path "$env:APPDATA\Claude")) { $target = "$env:APPDATA\Claude\claude_desktop_config.json" }

if ($target) {
  while (Get-Process -Name 'Claude' -ErrorAction SilentlyContinue) {
    Write-Host 'Claude Desktop is open. Close it completely (right-click its icon near the clock, then Quit).' -ForegroundColor Yellow
    Read-Host 'Press Enter when it is closed'
  }
  if (-not (Get-Command npx -ErrorAction SilentlyContinue)) {
    Write-Host 'Claude Desktop needs Node.js to connect. Install it from https://nodejs.org, then run this file again.' -ForegroundColor Yellow
  } else {
    $raw = ''
    if (Test-Path $target) { Copy-Item $target "$target.lc-backup" -Force; $raw = Get-Content $target -Raw }
    if ([string]::IsNullOrWhiteSpace($raw)) { $json = [pscustomobject]@{} } else { $json = $raw | ConvertFrom-Json }
    if (-not $json.PSObject.Properties['mcpServers']) { $json | Add-Member -NotePropertyName mcpServers -NotePropertyValue ([pscustomobject]@{}) }
    $mcpArgs = @('-y', 'mcp-remote', $Url)
    if ($Url.StartsWith('http://')) { $mcpArgs += '--allow-http' }
    $mcpArgs += @('--header', "Authorization: Bearer $Token")
    $entry = [pscustomobject]@{ command = 'npx'; args = $mcpArgs }
    if ($json.mcpServers.PSObject.Properties[$Name]) { $json.mcpServers.$Name = $entry } else { $json.mcpServers | Add-Member -NotePropertyName $Name -NotePropertyValue $entry }
    [IO.File]::WriteAllText($target, ($json | ConvertTo-Json -Depth 30), (New-Object Text.UTF8Encoding $false))
    $done += 'Claude Desktop'
  }
}

Write-Host ''
if ($done.Count -gt 0) {
  Write-Host ('Connected: ' + ($done -join ' and ')) -ForegroundColor Green
  Write-Host 'Now open Claude (restart it if it was open) and ask it to build a page.'
} else {
  Write-Host 'Could not find Claude Code or Claude Desktop on this computer. Install one, then run this file again.' -ForegroundColor Yellow
}
Write-Host ''
Read-Host 'Press Enter to close'
PS;

		$ps  = str_replace( "\r", '', $ps );
		$ps  = str_replace( array( '__URL__', '__TOKEN__' ), array( str_replace( "'", '', $url ), self::clean_token( $token ) ), $ps );
		$cmd = "@echo off\r\n" .
			"powershell -NoProfile -ExecutionPolicy Bypass -Command \"\$s=[IO.File]::ReadAllText('%~f0'); \$i=\$s.IndexOf('#PS-'+'START'); Invoke-Expression \$s.Substring(\$i)\"\r\n" .
			"exit /b\r\n" .
			"#PS-START\r\n" . str_replace( "\n", "\r\n", $ps ) . "\r\n";

		return $cmd;
	}

	/**
	 * macOS / Linux: a shell script.
	 *
	 * @param string $url
	 * @param string $token
	 * @return string
	 */
	public static function unix_script( $url, $token ) {
		$sh = <<<'SH'
#!/bin/bash
URL='__URL__'
TOKEN='__TOKEN__'
NAME='lc-addons-kit'
DONE=""
echo
echo "Connecting Claude to your website..."

if command -v claude >/dev/null 2>&1; then
  claude mcp remove "$NAME" --scope user >/dev/null 2>&1
  claude mcp add --transport http "$NAME" "$URL" --header "Authorization: Bearer $TOKEN" --scope user >/dev/null 2>&1 && DONE="Claude Code"
fi

if [ "$(uname)" = "Darwin" ]; then CFG="$HOME/Library/Application Support/Claude/claude_desktop_config.json"; else CFG="$HOME/.config/Claude/claude_desktop_config.json"; fi
if [ -d "$(dirname "$CFG")" ]; then
  while pgrep -x "Claude" >/dev/null 2>&1; do
    echo "Claude Desktop is open. Quit it completely (Claude menu, Quit), then press Enter."
    read -r _
  done
  if ! command -v npx >/dev/null 2>&1; then
    echo "Claude Desktop needs Node.js to connect. Install it from https://nodejs.org and run this again."
  elif command -v python3 >/dev/null 2>&1; then
    python3 - "$CFG" "$NAME" "$URL" "$TOKEN" <<'PY' && DONE="${DONE:+$DONE and }Claude Desktop"
import json, os, shutil, sys
cfg, name, url, token = sys.argv[1:5]
data = {}
if os.path.exists(cfg):
    shutil.copy(cfg, cfg + ".lc-backup")
    try:
        data = json.load(open(cfg)) or {}
    except Exception:
        data = {}
args = ["-y", "mcp-remote", url] + (["--allow-http"] if url.startswith("http://") else []) + ["--header", "Authorization: Bearer " + token]
data.setdefault("mcpServers", {})[name] = {"command": "npx", "args": args}
json.dump(data, open(cfg, "w"), indent=2)
PY
  else
    echo "python3 is needed to update Claude Desktop. Install it and run this again."
  fi
fi

echo
if [ -n "$DONE" ]; then
  echo "Connected: $DONE"
  echo "Now open Claude (restart it if it was open) and ask it to build a page."
else
  echo "Could not find Claude Code or Claude Desktop on this computer."
fi
echo
read -r -p "Press Enter to close" _
SH;

		// Always LF: a CRLF checkout of this file would otherwise break "#!/bin/bash" on Mac / Linux.
		$sh = str_replace( "\r", '', $sh );

		return str_replace( array( '__URL__', '__TOKEN__' ), array( str_replace( "'", '', $url ), self::clean_token( $token ) ), $sh ) . "\n";
	}
}
