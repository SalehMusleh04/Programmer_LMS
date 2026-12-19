# Run after the VM's first-boot setup finishes. No privileged Windows shell needed.
param([Parameter(Mandatory)][ipaddress]$GuestAddress)
$ErrorActionPreference = 'Stop'
$ip = $GuestAddress.IPAddressToString
if ($ip -notmatch '^(10\.|172\.(1[6-9]|2[0-9]|3[01])\.|192\.168\.)') {
    throw 'Supply the private IPv4 address of the dedicated Hyper-V guest.'
}
$dir = Join-Path $env:USERPROFILE 'ProgrammerLMS-VM\Judge0'
$envFile = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..\..\.env')).Path
$ssh = (Get-Command ssh.exe -CommandType Application).Source
$opts = @('-i', 'judge0_ed25519', '-o', 'IdentitiesOnly=yes', '-o', 'BatchMode=yes',
    '-o', 'ConnectTimeout=5', '-o', 'UserKnownHostsFile=judge0_hosts',
    '-o', 'HostKeyAlias=programmer-lms-judge0', '-o', 'StrictHostKeyChecking=accept-new')
Push-Location -LiteralPath $dir
try {
    $auth = & $ssh @opts "lms@$ip" 'sudo -n grep ^AUTHN_TOKEN= /opt/lms-judge/.env'
    if ($LASTEXITCODE -ne 0 -or $auth -isnot [string] -or $auth -cnotmatch '^AUTHN_TOKEN=([0-9a-f]{128})$') {
        throw 'Judge0 is not ready. Check cloud-init status in the guest.'
    }
    $token = $Matches[1]
    $existing = [IO.File]::ReadAllText($envFile)
    if ($existing -match '(?m)^JUDGE0_TOKEN=(.+?)\r?$' -and $Matches[1].Trim() -and $Matches[1].Trim() -cne $token) {
        throw 'A different Judge0 token is already configured.'
    }
    if ($existing -match '(?m)^JUDGE0_PORT=(\d+)' -and $Matches[1] -ne '2358') {
        throw 'The local port must be 2358 for this tunnel.'
    }
    $tunnel = Start-Process -FilePath $ssh -WorkingDirectory $dir -WindowStyle Hidden -PassThru -ArgumentList ($opts + @(
        '-o', 'ExitOnForwardFailure=yes', '-o', 'ServerAliveInterval=20', '-o', 'ServerAliveCountMax=3',
        '-N', '-L', '127.0.0.1:2358:127.0.0.1:2358', "lms@$ip"))
    Start-Sleep -Seconds 2
    if ($tunnel.HasExited) { throw 'SSH forwarding failed. Check whether the local port is already in use.' }
    if ($existing -notmatch '(?m)^JUDGE0_TOKEN=') {
        [IO.File]::AppendAllText($envFile, [Environment]::NewLine + "JUDGE0_TOKEN=$token" + [Environment]::NewLine)
    } elseif ($existing -match '(?m)^JUDGE0_TOKEN=[ \t]*\r?$') {
        $updated = $existing -replace '(?m)^JUDGE0_TOKEN=[ \t]*', "JUDGE0_TOKEN=$token"
        [IO.File]::WriteAllText($envFile, $updated, [Text.UTF8Encoding]::new($false))
    }
    Write-Output "Judge0 tunnel started on 127.0.0.1:2358 (PID $($tunnel.Id))."
} finally {
    Pop-Location
}
