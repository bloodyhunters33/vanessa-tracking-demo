$securePassword = Read-Host "Contraseña administrativa" -AsSecureString
$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)

try {
    $password = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)

    if ([string]::IsNullOrWhiteSpace($password)) {
        Write-Error "Debes ingresar una contraseña administrativa."
        exit 1
    }

    $env:ADMIN_PASSWORD = $password
    php -S localhost:8000
}
finally {
    if ($passwordPointer -ne [IntPtr]::Zero) {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
    }

    Remove-Item Env:ADMIN_PASSWORD -ErrorAction SilentlyContinue
}
