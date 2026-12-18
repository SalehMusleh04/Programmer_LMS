# Run from an elevated Windows PowerShell after enabling Hyper-V and rebooting.
# The VM has no shared host volumes. The seed ISO contains only a public key and install files.
#Requires -RunAsAdministrator
$ErrorActionPreference = 'Stop'
Import-Module Hyper-V
$vmName = 'ProgrammerLMS-Judge0'
$folder = Join-Path $env:USERPROFILE 'ProgrammerLMS-VM\Judge0'
$disk = (Get-Item -LiteralPath (Join-Path $folder 'ubuntu-judge0.vhd')).FullName
$seed = (Get-Item -LiteralPath (Join-Path $folder 'cidata.iso')).FullName
$vm = Get-VM -Name $vmName -ErrorAction SilentlyContinue
if (-not $vm) {
    $switch = Get-VMSwitch -Name 'Default Switch'
    if (-not (Test-VHD -Path $disk)) { throw 'Invalid guest disk.' }
    $vm = New-VM -Name $vmName -Generation 1 -MemoryStartupBytes 4GB -VHDPath $disk -SwitchName $switch.Name
    Set-VM -VM $vm -ProcessorCount 2 -AutomaticCheckpointsEnabled $false -AutomaticStartAction Nothing -AutomaticStopAction ShutDown
    $dvd = Get-VMDvdDrive -VM $vm
    if ($dvd) {
        Set-VMDvdDrive -VMDvdDrive $dvd -Path $seed
    } else {
        Add-VMDvdDrive -VM $vm -Path $seed
    }
} elseif ((Get-VMHardDiskDrive -VM $vm).Path -notcontains $disk) {
    throw 'A different VM already uses this name.'
}
if ($vm.State -eq 'Off') { Start-VM -VM $vm }
Get-VMNetworkAdapter -VMName $vmName | Select-Object VMName, SwitchName, IPAddresses
