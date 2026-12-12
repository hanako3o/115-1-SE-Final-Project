# Run from the repository root using PowerShell 7 and PHP with SQLite3.
$ErrorActionPreference = 'Stop'
$temp = New-Item -ItemType Directory -Path (Join-Path ([IO.Path]::GetTempPath()) ([guid]::NewGuid().ToString()))
$listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, 0)
$listener.Start()
$port = $listener.LocalEndpoint.Port
$listener.Stop()
$base = "http://127.0.0.1:$port"
$settings = @{
    'CI_ENVIRONMENT' = 'production'
    'database.defaultGroup' = 'tests'
    'database.tests.database' = (Join-Path $temp.FullName 'accounts.db')
    'database.tests.DBDriver' = 'SQLite3'
    'app.baseURL' = "$base/"
    'app.indexPage' = ''
    'session.savePath' = $temp.FullName
}
$original = @{}
$phpArgs = @()
if ('sqlite3' -notin (php -m)) { $phpArgs = @('-d', 'extension=sqlite3') }

function Read-Page($browser, $path, $form) {
    $argsMap = @{ Uri = "$base/$path"; WebSession = $browser }
    if ($form) { $argsMap.Method = 'Post'; $argsMap.Body = $form }
    Invoke-WebRequest @argsMap
}

function Submit($browser, $source, $target, $data) {
    $page = Read-Page $browser $source
    $csrf = [regex]::Match($page.Content, '<input type="hidden" name="([^"]+)" value="([^"]+)"')
    if (!$csrf.Success) { throw "Missing CSRF form at $source" }
    $data[$csrf.Groups[1].Value] = $csrf.Groups[2].Value
    Read-Page $browser $target $data
}

function Expect($page, $path, $message) {
    if ($page.BaseResponse.RequestMessage.RequestUri.AbsolutePath -ne "/$path" -or !$page.Content.Contains($message)) {
        $problem = [regex]::Match($page.Content, '<p class="form-error" role="alert">([^<]+)</p>').Groups[1].Value
        throw "Expected /$path containing '$message', got $($page.BaseResponse.RequestMessage.RequestUri.AbsolutePath). $problem"
    }
}

try {
    foreach ($key in $settings.Keys) {
        $original[$key] = [Environment]::GetEnvironmentVariable($key)
        [Environment]::SetEnvironmentVariable($key, $settings[$key])
    }
    php @phpArgs spark migrate --all -g tests
    if ($LASTEXITCODE -ne 0 -or !(Test-Path $settings['database.tests.database'])) { throw 'Test migration failed' }
    $server = Start-Process php -ArgumentList ($phpArgs + @('-S', "127.0.0.1:$port", '-t', 'public', 'public/index.php')) -PassThru -WindowStyle Hidden
    $admin = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $member = [Microsoft.PowerShell.Commands.WebRequestSession]::new()
    $password = [guid]::NewGuid().ToString('N')
    @($password, $password) | php @phpArgs spark shield:user create -n reviewer -e reviewer@example.test
    if ($LASTEXITCODE -ne 0) { throw 'CLI account creation failed' }
    $form = @{ username = 'applicant'; email = 'applicant@example.test'; password = $password; password_confirm = $password; role = 'admin'; status = 'approved' }
    Expect (Submit $member 'register' 'register' $form) 'login' '已送出一般會員申請'

    $credentials = @{ email = 'applicant@example.test'; password = $password }
    Expect (Submit $member 'login' 'login' $credentials) 'login' '帳號待審核'
    Expect (Read-Page $member 'account') 'login' 'type="password"'

    php @phpArgs spark accounts:approve-admin reviewer
    if ($LASTEXITCODE -ne 0) { throw 'Administrator bootstrap failed' }
    Expect (Submit $admin 'login' 'login' @{email='reviewer@example.test'; password=$password}) 'account' '帳號管理'
    foreach ($pass in 1..2) {
        php @phpArgs spark db:seed RoomSeeder
        if ($LASTEXITCODE -ne 0) { throw 'Room catalog seed failed' }
    }
    $roomsPage = Read-Page $admin 'admin/spaces'
    $catalog = Get-Content -LiteralPath 'app/Config/room-photos.json' -Raw -Encoding UTF8 | ConvertFrom-Json
    $codes = @($catalog.rooms.PSObject.Properties.Name)
    Expect $roomsPage 'admin/spaces' ("共 {0} 間" -f $codes.Count)
    foreach ($code in $codes) {
        if (!$roomsPage.Content.Contains(">$code</span>")) { throw "Missing managed room $code" }
    }
    $roomPage = Read-Page $member 'spaces/catalog/112'
    $roomRoute = $roomPage.BaseResponse.RequestMessage.RequestUri.AbsolutePath.TrimStart('/')
    $roomId = $roomRoute.Split('/')[-1]
    $edit = "admin/spaces/$roomId/edit"
    $photoAction = "admin/spaces/$roomId/photos"
    $photo = Get-Item -LiteralPath 'public/images/rooms/112/01.jpg'
    function Change-RoomPhoto($operation, $file, $key) {
        $formPage = Read-Page $admin $edit
        $csrf = [regex]::Match($formPage.Content, '<input type="hidden" name="([^"]+)" value="([^"]+)"')
        if (!$csrf.Success) { throw 'Missing photo form token' }
        $fields = @{ operation = $operation }
        $fields[$csrf.Groups[1].Value] = $csrf.Groups[2].Value
        if ($file) { $fields.photo = $file }
        if ($key) { $fields.photo_key = $key }
        Invoke-WebRequest -Uri "$base/$photoAction" -WebSession $admin -Method Post -Form $fields
    }
    Expect (Read-Page $admin $edit) $edit 'edit-cover'
    try {
        Expect (Change-RoomPhoto 'cover' $photo) $edit '已更新教室照片'
        $coverPage = Read-Page $member $roomRoute
        $cover = [regex]::Match([Net.WebUtility]::HtmlDecode($coverPage.Content), 'class="detail-cover" src="([^"]+/photo/[^"]+)"')
        if (!$cover.Success) { throw 'Uploaded cover missing from public page' }
        $image = Invoke-WebRequest -Uri $cover.Groups[1].Value
        if ($image.Headers['Content-Type'] -notcontains 'image/jpeg') { throw 'Uploaded cover is not served as JPEG' }
        Expect (Change-RoomPhoto 'restore') $edit '已更新教室照片'
        $removed = Invoke-WebRequest -Uri $cover.Groups[1].Value -SkipHttpErrorCheck
        if ([int] $removed.StatusCode -ne 404) { throw 'Former cover URL is still public' }
        $added = Change-RoomPhoto 'add' $photo
        Expect $added $edit '已更新教室照片'
        $key = [regex]::Match($added.Content, 'name="photo_key" value="([a-f0-9]{32}\.jpg)"')
        if (!$key.Success) { throw 'Missing uploaded photo key' }
        $addedKey = $key.Groups[1].Value
        Expect (Change-RoomPhoto 'replace' $photo $addedKey) $edit '已更新教室照片'
        $removedPhoto = Change-RoomPhoto 'remove' $null $addedKey
        Expect $removedPhoto $edit '已更新教室照片'
        if ($removedPhoto.Content.Contains($addedKey)) { throw 'Removed photo still appears in admin' }
        Expect (Change-RoomPhoto 'cover' (Get-Item -LiteralPath 'README.md')) $edit 'JPG、PNG 或 WebP'
        $defaultKey = 'images/rooms/112/01.jpg'
        Expect (Change-RoomPhoto 'remove' $null $defaultKey) $edit '已更新教室照片'
        if ([Net.WebUtility]::HtmlDecode((Read-Page $member $roomRoute).Content).Contains($defaultKey)) {
            throw 'Removed catalog photo still appears in public gallery'
        }
    } finally {
        $null = Change-RoomPhoto 'restore'
        if ($addedKey) { $null = Change-RoomPhoto 'remove' $null $addedKey }
    }
    Write-Output 'PASS: photo preview, upload, replacement, removal, file validation and cover restore'
    $list = Read-Page $admin 'admin/accounts'
    if ([Net.WebUtility]::HtmlDecode($list.Content) -notmatch '(?s)<td>applicant</td>\s*<td>待審核</td>\s*<td>一般會員</td>.*?admin/accounts/(\d+)') {
        throw 'Public registration did not produce a pending member'
    }
    $target = "admin/accounts/$($Matches[1])"
    Expect (Submit $admin 'admin/accounts' $target @{role='member'; status='approved'}) 'admin/accounts' '已更新帳號'
    Expect (Submit $member 'login' 'login' $credentials) 'account' '您已通過審核'
    Expect (Read-Page $member 'admin/accounts') '' '管院空間服務'
    Expect (Submit $admin 'admin/accounts' $target @{role='teacher'; status='approved'}) 'admin/accounts' '<td>教師</td>'
    Expect (Submit $admin 'admin/accounts' $target @{role='teacher'; status='rejected'}) 'admin/accounts' '已退件'
    Expect (Read-Page $member 'account') 'login' '帳號申請已退件'
    Expect (Submit $member 'login' 'login' $credentials) 'login' '帳號申請已退件'
    Expect (Read-Page $admin 'logout') 'login' 'type="password"'
    Expect (Read-Page $admin 'admin/accounts') 'login' 'type="password"'
    Write-Output 'PASS: registration, pending, approval, role assignment, member access, rejection, session revocation and logout'
} finally {
    if ($server -and !$server.HasExited) { $server.Kill(); $server.WaitForExit() }
    foreach ($key in $original.Keys) { [Environment]::SetEnvironmentVariable($key, $original[$key]) }
    $resolved = (Resolve-Path -LiteralPath $temp.FullName).Path
    if ([IO.Path]::GetDirectoryName($resolved) -eq [IO.Path]::TrimEndingDirectorySeparator([IO.Path]::GetTempPath())) {
        Remove-Item -LiteralPath $resolved -Recurse -Force
    }
}
