# Vanessa - rastreo

Este proyecto sirve una página pública de rastreo y un panel administrativo.

## Ejecutar localmente

1. Inicia el servidor con el iniciador administrativo:

   ```powershell
   .\start-server.ps1
   ```

2. Escribe la contraseña administrativa cuando se solicite.

3. Abre:

   - `http://localhost:8000/index.html` para ver la página informativa,
     rastrear paquetes y acceder al panel administrador.

El botón **Acceso Admin** abre el acceso dentro de la misma página. La ruta
`admin.html` también redirecciona a ese acceso.

Desde el panel administrativo puedes seleccionar cualquier estado, incluso uno
anterior, para corregir una configuración errónea. Al regresar a un estado
anterior, los estados posteriores se eliminan del historial visible.

Si ya tienes un servidor PHP activo, debes detenerlo y volver a iniciar
`start-server.ps1`. Una contraseña configurada después de iniciar el servidor
no se aplica al proceso PHP que ya está ejecutándose.

El archivo `tracking.json` guarda los estados nacionales. En producción, el
servidor debe usar HTTPS y la variable `ADMIN_PASSWORD` debe mantenerse privada.

## Demostración en GitHub Pages

GitHub Pages no ejecuta PHP. Para la muestra pública, la página usa datos locales
del navegador y la contraseña de demostración `admin1234`. Esta versión no debe
usarse como administración real.

La URL de la demostración será:

```text
https://bloodyhunters33.github.io/vanessa-tracking-demo/
```

Código de ejemplo: `DEMO12345`.

También está disponible el código `TBA337182637385` con seguimiento nacional
de demostración.

Cuando una consulta pública no encuentra seguimiento nacional, el servidor
consulta CargoTrack. Si CargoTrack confirma `IN DESTINATION COUNTRY`, el sistema
crea automáticamente el estado “Recibido en Managua” y muestra la tabla nacional.
