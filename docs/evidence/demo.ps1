# Skrip demo presentasi: happy path, double-click, cancel vs complete,
# dan bukti konkurensi lewat Apache Laragon.
#
# Jalankan dari root repo:
#   powershell -ExecutionPolicy Bypass -File docs\evidence\demo.ps1
#   powershell -ExecutionPolicy Bypass -File docs\evidence\demo.ps1 -IncludeContrast
#
# Opsi -IncludeContrast menjalankan demo kontras WITHOUT unique index.
# WAJIB: Apache Laragon aktif, database sudah di-migrate --seed.

param(
    [string]$BaseUrl = 'http://127.0.0.1/api/v1',
    [string]$HostHeader = 'clinic-api.test',
    [string]$BackendDir = 'backend',
    [switch]$IncludeContrast
)

$ErrorActionPreference = 'Stop'

function Invoke-Api {
    param(
        [string]$Method = 'GET',
        [string]$Path,
        [string]$Token,
        [hashtable]$Body
    )

    $curlArgs = @('-s', '-X', $Method, '-H', "Host: $HostHeader", '-H', 'Accept: application/json')
    if ($Token) { $curlArgs += @('-H', "Authorization: Bearer $Token") }

    $tmp = [System.IO.Path]::GetTempFileName()
    $bodyFile = $null
    try {
        if ($Body) {
            # PowerShell 5.1 merusak kutip di argumen native, jadi body lewat file.
            $bodyFile = [System.IO.Path]::GetTempFileName()
            [System.IO.File]::WriteAllText($bodyFile, ($Body | ConvertTo-Json -Compress))
            $curlArgs += @('-H', 'Content-Type: application/json', '--data-binary', "@$bodyFile")
        }

        $code = & curl.exe @curlArgs -o $tmp -w '%{http_code}' "$BaseUrl/$Path"
        $raw = Get-Content -LiteralPath $tmp -Raw -ErrorAction SilentlyContinue
    } finally {
        Remove-Item -LiteralPath $tmp -ErrorAction SilentlyContinue
        if ($bodyFile) { Remove-Item -LiteralPath $bodyFile -ErrorAction SilentlyContinue }
    }

    $parsed = $null
    if ($raw) {
        try { $parsed = $raw | ConvertFrom-Json } catch { $parsed = $raw }
    }

    return [pscustomobject]@{ Code = [int]$code; Body = $parsed }
}

function Show-Step {
    param([string]$Title, [object]$Result)
    Write-Host "`n== $Title ==" -ForegroundColor Cyan
    Write-Host "HTTP $($Result.Code) $($Result.Body | ConvertTo-Json -Depth 5 -Compress)"
}

function Assert-Code {
    param([string]$Label, [object]$Result, [int[]]$Expected)
    if ($Expected -notcontains $Result.Code) {
        throw "${Label}: diharapkan $($Expected -join '/'), didapat $($Result.Code)."
    }
    Write-Host "OK: $Label ($($Result.Code))" -ForegroundColor Green
}

# 1. Konektivitas + login demo -------------------------------------------------
Show-Step 'Ping' (Invoke-Api -Path 'ping')

$staff = Invoke-Api -Method POST -Path 'auth/login' -Body @{
    email = 'resepsionis@clinic.test'; password = 'password'
}
Assert-Code 'Login resepsionis' $staff @(200)
$staffToken = $staff.Body.data.token

$patient = Invoke-Api -Method POST -Path 'auth/login' -Body @{
    email = 'pasien01@clinic.test'; password = 'password'
}
Assert-Code 'Login pasien01' $patient @(200)
$patientToken = $patient.Body.data.token

# 2. Happy path: pilih dokter + slot pertama yang tersedia --------------------
$doctors = Invoke-Api -Path 'doctors' -Token $patientToken
Assert-Code 'Daftar dokter' $doctors @(200)

$doctor = $doctors.Body.data | Where-Object { $_.is_active -and $_.schedules.Count -gt 0 } | Select-Object -First 1
if (-not $doctor) { throw 'Tidak ada dokter aktif dengan jadwal. Jalankan php artisan migrate --seed.' }

$slot = $null
$slotDate = $null
foreach ($offset in 1..14) {
    $candidateDate = (Get-Date).AddDays($offset).ToString('yyyy-MM-dd')
    $slots = Invoke-Api -Path "doctors/$($doctor.id)/slots?date=$candidateDate" -Token $patientToken
    if ($slots.Code -ne 200) { continue }
    $available = $slots.Body.data.slots | Where-Object { $_.is_available } | Select-Object -First 1
    if ($available) { $slot = $available; $slotDate = $candidateDate; break }
}
if (-not $slot) { throw 'Tidak ada slot tersedia dalam 14 hari ke depan.' }

Write-Host "`nDokter: $($doctor.name) | Tanggal: $slotDate | Slot: $($slot.start)" -ForegroundColor Yellow

$bookingBody = @{ doctor_id = $doctor.id; slot_start = $slot.start; reason = 'Demo presentasi' }
$first = Invoke-Api -Method POST -Path 'appointments' -Token $patientToken -Body $bookingBody
Assert-Code 'Booking pertama' $first @(200, 201)
$appointmentId = $first.Body.data.id
Write-Host "Appointment ID: $appointmentId" -ForegroundColor Yellow

# 3. Double-click idempotent ---------------------------------------------------
$second = Invoke-Api -Method POST -Path 'appointments' -Token $patientToken -Body $bookingBody
Assert-Code 'Booking ulang (double-click)' $second @(200)
if ($second.Body.data.id -ne $appointmentId) { throw 'Double-click menghasilkan ID berbeda (idempotensi gagal).' }
Write-Host 'OK: ID appointment sama -> idempoten.' -ForegroundColor Green

# 4. Cancel vs complete --------------------------------------------------------
$cancel = Invoke-Api -Method PATCH -Path "appointments/$appointmentId/cancel" -Token $staffToken -Body @{ cancel_reason = 'Demo cancel' }
Assert-Code 'Resepsionis membatalkan janji' $cancel @(200)

$freed = Invoke-Api -Path "doctors/$($doctor.id)/slots?date=$slotDate" -Token $patientToken
$freedSlot = $freed.Body.data.slots | Where-Object { $_.start -eq $slot.start } | Select-Object -First 1
if (-not $freedSlot.is_available) { throw 'Slot tidak kembali tersedia setelah cancel.' }
Write-Host 'OK: slot kembali tersedia setelah cancel.' -ForegroundColor Green

$again = Invoke-Api -Method POST -Path 'appointments' -Token $patientToken -Body $bookingBody
Assert-Code 'Booking ulang setelah cancel' $again @(200, 201)
$secondId = $again.Body.data.id

$completed = Invoke-Api -Method PATCH -Path "appointments/$secondId/complete" -Token $staffToken
Assert-Code 'Resepsionis menandai selesai' $completed @(200)
if ($completed.Body.data.status -ne 'COMPLETED') { throw 'Status tidak berubah menjadi COMPLETED.' }

$lateCancel = Invoke-Api -Method PATCH -Path "appointments/$secondId/cancel" -Token $staffToken
Assert-Code 'Cancel janji selesai ditolak' $lateCancel @(409)
if ($lateCancel.Body.code -ne 'INVALID_STATE_TRANSITION') { throw "Kode error tidak sesuai: $($lateCancel.Body.code)" }
Write-Host 'OK: transisi status dijaga UPDATE ... WHERE status=BOOKED.' -ForegroundColor Green

# 5. Konkurensi lewat Apache ---------------------------------------------------
$absoluteBackend = Resolve-Path -LiteralPath $BackendDir
$artisan = Join-Path $absoluteBackend 'artisan'
Push-Location $absoluteBackend
try {
    Write-Host "`n== Skenario A/B: 50 request serentak ==" -ForegroundColor Cyan
    $raceArgs = @(
        'clinic:concurrency-test', '--requests=50', '--scenario=both',
        "--host=$HostHeader", '--url=http://127.0.0.1/api/v1'
    )
    & php $artisan @raceArgs

    if ($IncludeContrast) {
        Write-Host "`n== KONTRAS: 20 request tanpa unique index ==" -ForegroundColor Cyan
        $contrastArgs = @(
            'clinic:concurrency-test', '--requests=20', '--scenario=both',
            "--host=$HostHeader", '--url=http://127.0.0.1/api/v1', '--contrast'
        )
        & php $artisan @contrastArgs
    }
} finally {
    Pop-Location
}

Write-Host "`nDemo selesai." -ForegroundColor Cyan
