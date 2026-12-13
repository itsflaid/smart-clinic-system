param(
    [string]$BaseUrl = 'http://127.0.0.1/api/v1',
    [string]$HostHeader = 'clinic-api.test'
)

$ErrorActionPreference = 'Stop'
$script:failures = 0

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
            $bodyFile = [System.IO.Path]::GetTempFileName()
            [System.IO.File]::WriteAllText($bodyFile, ($Body | ConvertTo-Json -Compress -Depth 8))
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

function Check {
    param([string]$Label, [object]$Result, [int[]]$Expected, [string]$Code)
    $ok = $Expected -contains $Result.Code
    if ($ok -and $Code -and $Result.Body -and $Result.Body.code -ne $Code) { $ok = $false }
    if ($ok) {
        Write-Host "PASS  $Label (HTTP $($Result.Code) $($Result.Body.code))"
    } else {
        $script:failures++
        Write-Host "FAIL  $Label (HTTP $($Result.Code) $($Result.Body.code); expected $($Expected -join '/') $Code)" -ForegroundColor Red
    }
}

function Register-Patient {
    param([string]$Suffix)
    $email = "serang-$Suffix-$(Get-Date -Format 'HHmmssfff')@clinic.test"
    $r = Invoke-Api -Method POST -Path 'auth/register' -Body @{
        name = "Serang $Suffix"; email = $email; password = 'password123';
        password_confirmation = 'password123'; birth_date = '2000-01-01'; gender = 'L'; phone = '0811'
    }
    if ($r.Code -ne 201) { throw "Register $Suffix gagal: $($r.Code) $($r.Body | ConvertTo-Json -Compress)" }
    return [pscustomobject]@{ Token = $r.Body.data.token; PatientId = $r.Body.data.user.patient.id; Email = $email }
}

function Login {
    param([string]$Email, [string]$Password = 'password')
    $r = Invoke-Api -Method POST -Path 'auth/login' -Body @{ email = $Email; password = $Password }
    if ($r.Code -ne 200) { throw "Login $Email gagal: $($r.Code)" }
    return $r.Body.data.token
}

function LocalIsoToUtc {
    param([string]$Local, [string]$Offset = '+08:00')
    $dto = [datetimeoffset]::Parse("$Local$Offset")
    return $dto.ToUniversalTime()
}

$staffToken = Login 'resepsionis@clinic.test'

# Dokter uji: semua hari 00:00-23:30 agar skenario bisa memakai tanggal berapa pun.
$doctor = Invoke-Api -Method POST -Path 'doctors' -Token $staffToken -Body @{ name = "dr. Uji Serang $(Get-Date -Format 'HHmmss')"; specialization = 'Umum' }
Check 'Buat dokter uji' $doctor @(201)
$doctorId = $doctor.Body.data.id
$schedules = @()
foreach ($day in 1..7) {
    $schedules += @{ day_of_week = $day; start_time = '00:00'; end_time = '23:30' }
}
$sched = Invoke-Api -Method PUT -Path "doctors/$doctorId/schedules" -Token $staffToken -Body @{ schedules = $schedules }
Check 'Pasang jadwal dokter uji (7 hari)' $sched @(200)
$slotCount = @($sched.Body.data.schedules).Count
Write-Host "      jadwal terpasang: $slotCount blok"

$pA = Register-Patient 'A'
$pB = Register-Patient 'B'
$pC = Register-Patient 'C'
$pD = Register-Patient 'D'
$pE = Register-Patient 'E'

# --- 1. Offset berbeda untuk momen yang sama ---
$same1 = [datetimeoffset]::Parse('2026-12-14T02:00:00Z')
$variants = @(
    $same1.UtcDateTime.ToString("yyyy-MM-dd'T'HH:mm:ss'Z'"),
    $same1.ToOffset([timespan]::FromHours(8)).ToString("yyyy-MM-dd'T'HH:mm:sszzz"),
    $same1.ToOffset([timespan]::FromHours(9)).ToString("yyyy-MM-dd'T'HH:mm:sszzz"),
    $same1.UtcDateTime.ToString("yyyy-MM-dd'T'HH:mm:ss")
)
Write-Host "`n-- Offset: $($variants -join ' | ') --"
$first = Invoke-Api -Method POST -Path 'appointments' -Token $pA.Token -Body @{ doctor_id = $doctorId; slot_start = $variants[0]; reason = 'offset' }
Check 'Booking pertama (Z)' $first @(201)
$ids = @($pB, $pC, $pD, $pE)
for ($i = 1; $i -lt 4; $i++) {
    $r = Invoke-Api -Method POST -Path 'appointments' -Token $ids[$i - 1].Token -Body @{ doctor_id = $doctorId; slot_start = $variants[$i]; reason = 'offset' }
    Check "Offset $($variants[$i]) ditolak" $r @(409) 'SLOT_TAKEN'
}

# --- 2. slot_start tidak valid ---
Write-Host "`n-- slot_start tidak valid --"
Check 'slot_start sampah' (Invoke-Api -Method POST -Path 'appointments' -Token $pB.Token -Body @{ doctor_id = $doctorId; slot_start = 'bukan-waktu' }) @(422) 'VALIDATION_ERROR'
Check 'menit di luar grid (10:15 WITA)' (Invoke-Api -Method POST -Path 'appointments' -Token $pB.Token -Body @{ doctor_id = $doctorId; slot_start = '2026-12-14T10:15:00+08:00' }) @(422) 'SLOT_INVALID'
Check 'ada detik (02:00:30Z)' (Invoke-Api -Method POST -Path 'appointments' -Token $pB.Token -Body @{ doctor_id = $doctorId; slot_start = '2026-12-14T02:00:30Z' }) @(422) 'SLOT_INVALID'
Check 'masa lalu (2026-12-12 09:00 WITA)' (Invoke-Api -Method POST -Path 'appointments' -Token $pB.Token -Body @{ doctor_id = $doctorId; slot_start = '2026-12-12T09:00:00+08:00' }) @(422) 'SLOT_IN_PAST'
Check 'lebih dari 30 hari' (Invoke-Api -Method POST -Path 'appointments' -Token $pB.Token -Body @{ doctor_id = $doctorId; slot_start = '2027-02-01T10:00:00+08:00' }) @(422) 'SLOT_TOO_FAR'

# --- 3. Akses lintas pasien ---
Write-Host "`n-- Akses lintas pasien --"
$apA = Invoke-Api -Method POST -Path 'appointments' -Token $pA.Token -Body @{ doctor_id = $doctorId; slot_start = '2026-12-14T11:00:00+08:00'; reason = 'milik A' }
Check 'A booking 11:00 WITA' $apA @(201)
$apAId = $apA.Body.data.id
Check 'B baca appointment A' (Invoke-Api -Path "appointments/$apAId" -Token $pB.Token) @(403, 404)
Check 'B batalkan appointment A' (Invoke-Api -Method PATCH -Path "appointments/$apAId/cancel" -Token $pB.Token -Body @{}) @(403, 404)
Check 'B buka rekam medis appointment A' (Invoke-Api -Path "appointments/$apAId/medical-record" -Token $pB.Token) @(403, 404)
$listB = Invoke-Api -Path 'appointments' -Token $pB.Token
$leaked = @($listB.Body.data | Where-Object { $_.id -eq $apAId }).Count
Check 'Daftar janji B tidak memuat janji A' ([pscustomobject]@{ Code = $(if ($leaked -eq 0) { 200 } else { 500 }); Body = @{ code = '-' } }) @(200)

# --- 4. patient_id dari body diabaikan; pasien memanggil endpoint resepsionis ---
Write-Host "`n-- Penyamaran patient_id dan role --"
$spoof = Invoke-Api -Method POST -Path 'appointments' -Token $pC.Token -Body @{ doctor_id = $doctorId; slot_start = '2026-12-14T13:00:00+08:00'; patient_id = $pB.PatientId; reason = 'spoof' }
Check 'C kirim patient_id B diabaikan' $spoof @(201)
if ($spoof.Body.data.patient_id -eq $pC.PatientId) { Write-Host 'PASS  patient_id tersimpan milik C' } else { $script:failures++; Write-Host "FAIL  patient_id tersimpan $($spoof.Body.data.patient_id), bukan $($pC.PatientId)" -ForegroundColor Red }
Check 'Pasien GET /patients' (Invoke-Api -Path 'patients' -Token $pC.Token) @(403) 'FORBIDDEN'
Check 'Pasien POST /doctors' (Invoke-Api -Method POST -Path 'doctors' -Token $pC.Token -Body @{ name = 'x'; specialization = 'Umum' }) @(403) 'FORBIDDEN'
Check 'Pasien tandai selesai janji A' (Invoke-Api -Method PATCH -Path "appointments/$apAId/complete" -Token $pC.Token -Body @{}) @(403) 'FORBIDDEN'

# --- 5. Jendela pembatalan ---
Write-Host "`n-- Jendela pembatalan (< 2 jam) --"
$nowLocal = [datetimeoffset]::Now.ToOffset([timespan]::FromHours(8))
$slotLocal = $nowLocal.AddMinutes(70)
$minute = if ($slotLocal.Minute -lt 30) { 30 } else { 0 }
$hour = if ($slotLocal.Minute -lt 30) { $slotLocal.Hour } else { ($slotLocal.Hour + 1) % 24 }
$slotText = ('{0:yyyy-MM-dd}T{1:D2}:{2:D2}:00+08:00' -f $slotLocal, $hour, $minute)
Write-Host "      now=$($nowLocal.ToString('HH:mm')) slot=$slotText"
$late = Invoke-Api -Method POST -Path 'appointments' -Token $pA.Token -Body @{ doctor_id = $doctorId; slot_start = $slotText; reason = 'jendela' }
Check 'A booking slot < 2 jam lagi' $late @(200, 201)
$lateId = $late.Body.data.id
Check 'Pasien batal < 2 jam ditolak' (Invoke-Api -Method PATCH -Path "appointments/$lateId/cancel" -Token $pA.Token -Body @{}) @(422) 'CANCEL_WINDOW_PASSED'
Check 'Resepsionis batal < 2 jam boleh' (Invoke-Api -Method PATCH -Path "appointments/$lateId/cancel" -Token $staffToken -Body @{ cancel_reason = 'uji' }) @(200)

# --- 6. Tanpa token / token setelah logout ---
Write-Host "`n-- Token --"
Check 'GET /appointments tanpa token' (Invoke-Api -Path 'appointments') @(401) 'UNAUTHENTICATED'
$pF = Register-Patient 'F'
Check 'Logout F' (Invoke-Api -Method POST -Path 'auth/logout' -Token $pF.Token) @(204)
Check 'Token F dipakai setelah logout' (Invoke-Api -Path 'auth/me' -Token $pF.Token) @(401) 'UNAUTHENTICATED'

# --- 7. Nonaktifkan lalu aktifkan dokter ---
Write-Host "`n-- Dokter nonaktif/aktif --"
Check 'Nonaktifkan dokter uji' (Invoke-Api -Method PUT -Path "doctors/$doctorId" -Token $staffToken -Body @{ is_active = $false }) @(200)
$staffList = Invoke-Api -Path 'doctors' -Token $staffToken
$seen = @($staffList.Body.data | Where-Object { $_.id -eq $doctorId }).Count
Check 'Resepsionis masih melihat dokter nonaktif' ([pscustomobject]@{ Code = $(if ($seen -eq 1) { 200 } else { 500 }); Body = @{ code = '-' } }) @(200)
$patList = Invoke-Api -Path 'doctors' -Token $pA.Token
$hidden = @($patList.Body.data | Where-Object { $_.id -eq $doctorId }).Count
Check 'Pasien tidak melihat dokter nonaktif' ([pscustomobject]@{ Code = $(if ($hidden -eq 0) { 200 } else { 500 }); Body = @{ code = '-' } }) @(200)
Check 'Booking dokter nonaktif ditolak' (Invoke-Api -Method POST -Path 'appointments' -Token $pB.Token -Body @{ doctor_id = $doctorId; slot_start = '2026-12-14T14:00:00+08:00' }) @(422) 'SLOT_INVALID'
Check 'Aktifkan lagi dokter uji' (Invoke-Api -Method PUT -Path "doctors/$doctorId" -Token $staffToken -Body @{ is_active = $true }) @(200)

# --- 8. Ganti jadwal dokter yang sudah punya booking ---
Write-Host "`n-- Ganti jadwal saat sudah ada booking --"
$keepId = $apAId
$change = Invoke-Api -Method PUT -Path "doctors/$doctorId/schedules" -Token $staffToken -Body @{ schedules = @(@{ day_of_week = 7; start_time = '00:00'; end_time = '23:30' }) }
Check 'Ganti jadwal jadi hari Minggu saja' $change @(200)
$kept = Invoke-Api -Path "appointments/$keepId" -Token $pA.Token
Check 'Booking lama tetap ada' $kept @(200)
if ($kept.Body.data.status -eq 'BOOKED') { Write-Host 'PASS  status booking lama tetap BOOKED' } else { $script:failures++; Write-Host "FAIL  status berubah: $($kept.Body.data.status)" -ForegroundColor Red }
$slots = Invoke-Api -Path "doctors/$doctorId/slots?date=2026-12-14" -Token $pA.Token
$slotAt = @($slots.Body.data.slots | Where-Object { $_.start -eq '2026-12-14T03:00:00+00:00' }).Count
Check 'Slot 11:00 hilang dari jadwal baru' ([pscustomobject]@{ Code = $(if ($slotAt -eq 0) { 200 } else { 500 }); Body = @{ code = '-' } }) @(200)
Check 'Booking baru di slot lama ditolak' (Invoke-Api -Method POST -Path 'appointments' -Token $pB.Token -Body @{ doctor_id = $doctorId; slot_start = '2026-12-14T11:00:00+08:00' }) @(422) 'SLOT_INVALID'

# Bersihkan: nonaktifkan dokter uji.
Invoke-Api -Method PUT -Path "doctors/$doctorId" -Token $staffToken -Body @{ is_active = $false } | Out-Null

Write-Host "`nSelesai. Kegagalan: $script:failures"
