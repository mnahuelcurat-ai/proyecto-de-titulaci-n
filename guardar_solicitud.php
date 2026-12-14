<?php

require_once __DIR__ . '/includes/solicitud_seguridad.php';

// Comprobar el método de solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: solicitar_minimarket.php');
    exit;
}

// Comprobar que se hayan recibido los datos del formulario
if (empty($_POST) && empty($_FILES)) {
    solicitud_volver(
        'error',
        'No se recibió el formulario. Comprueba el tamaño de los archivos.'
    );
}

// Validar el token de seguridad CSRF
$csrf = $_POST['csrf'] ?? null;

if (
    !is_string($csrf) ||
    empty($_SESSION['csrf_solicitud']) ||
    !hash_equals($_SESSION['csrf_solicitud'], $csrf)
) {
    solicitud_volver(
        'error',
        'La sesión del formulario expiró. Intenta nuevamente.'
    );
}

// Obtener los datos comerciales del formulario
$datos = [];

foreach ([
    'nombre_minimarket',
    'direccion',
    'telefono',
    'id_zona',
    'descripcion'
] as $campo) {

    $valor = $_POST[$campo] ?? '';

    $datos[$campo] = is_string($valor)
        ? trim($valor)
        : '';
}

// Conservar los datos ingresados en caso de error
$_SESSION['solicitud_datos'] = $datos;


// Validar los archivos adjuntos a la solicitud
function solicitud_archivo(
    string $campo,
    array $tipos,
    int $maximo,
    bool $obligatorio
): ?array {

    $archivo = $_FILES[$campo] ?? null;

    // Comprobar si se seleccionó un archivo
    if (
        !$archivo ||
        ($archivo['error'] ?? null) === UPLOAD_ERR_NO_FILE
    ) {

        if ($obligatorio) {
            throw new DomainException(
                'Debes adjuntar la patente comercial.'
            );
        }

        return null;
    }

    // Comprobar que el archivo se haya recibido correctamente
    if (
        ($archivo['error'] ?? null) !== UPLOAD_ERR_OK ||
        !is_string($archivo['tmp_name'] ?? null) ||
        !is_uploaded_file($archivo['tmp_name'])
    ) {
        throw new DomainException(
            'No se pudo recibir el archivo. Revisa el tamaño permitido.'
        );
    }

    // Validar el tamaño del archivo
    $tamano = filesize($archivo['tmp_name']);

    if (!$tamano || $tamano > $maximo) {
        throw new DomainException(
            'El archivo está vacío o supera el tamaño permitido.'
        );
    }

    // Comprobar el formato real del archivo
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file(
        $archivo['tmp_name']
    );

    if (!isset($tipos[$mime])) {
        throw new DomainException(
            'Formato de archivo no permitido.'
        );
    }

    // Realizar una comprobación adicional si es una imagen
    if (
        strpos($mime, 'image/') === 0 &&
        (getimagesize($archivo['tmp_name'])['mime'] ?? '') !== $mime
    ) {
        throw new DomainException('La imagen no es válida.');
    }

    // Devolver la ruta temporal y un nombre aleatorio
    return [
        $archivo['tmp_name'],
        bin2hex(random_bytes(24)) . '.' . $tipos[$mime]
    ];
}


// Registrar los archivos guardados y el estado de la transacción
$guardados = [];
$transaccion = false;

try {

    // Validar los datos comerciales
    foreach ([
        'nombre_minimarket' => 255,
        'direccion' => 255,
        'telefono' => 15,
        'descripcion' => 500
    ] as $campo => $maximo) {

        if (
            ($campo !== 'descripcion' && $datos[$campo] === '') ||
            mb_strlen($datos[$campo], 'UTF-8') > $maximo
        ) {
            throw new DomainException(
                'Completa correctamente los campos del minimarket.'
            );
        }
    }

    // Validar la zona seleccionada
    $zona = filter_var(
        $datos['id_zona'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$zona) {
        throw new DomainException('Selecciona una zona válida.');
    }

    // Validar la documentación comercial obligatoria
    $documento = solicitud_archivo(
        'documento_comercial',
        [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png'
        ],
        5 * 1024 * 1024,
        true
    );

    // Validar la fotografía opcional del minimarket
    $foto = solicitud_archivo(
        'imagen',
        [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ],
        2 * 1024 * 1024,
        false
    );

    // Iniciar la transacción
    $conexion->begin_transaction();

    $transaccion = true;

    // Comprobar los datos y la disponibilidad de la cuenta
    $usuario = solicitud_usuario($conexion, true);

    if (
        !$usuario ||
        trim($usuario['nombre'] ?? '') === '' ||
        !normalizarRutValido($usuario['rut'] ?? '') ||
        !filter_var($usuario['gmail'] ?? '', FILTER_VALIDATE_EMAIL)
    ) {
        throw new DomainException(
            'Necesitas una cuenta de cliente activa con datos válidos.'
        );
    }

    $id = (int) $usuario['id_usuario'];

    // Impedir solicitudes pendientes duplicadas
    if (solicitud_pendiente($conexion, $id)) {
        throw new DomainException(
            'Ya tienes una solicitud pendiente.'
        );
    }

    // Comprobar que la zona exista en la base de datos
    $stmt = $conexion->prepare(
        'SELECT id
        FROM zona
        WHERE id = ?'
    );

    $stmt->bind_param('i', $zona);
    $stmt->execute();

    if (!$stmt->get_result()->num_rows) {
        throw new DomainException('La zona no existe.');
    }

    $stmt->close();

    // Guardar la documentación comercial en la carpeta privada
    $destino = solicitud_carpeta_privada()
        . DIRECTORY_SEPARATOR
        . $documento[1];

    if (!move_uploaded_file($documento[0], $destino)) {
        throw new RuntimeException(
            'Error al guardar documento.'
        );
    }

    $guardados[] = $destino;

    // Guardar la fotografía pública del minimarket
    $imagen = null;

    if ($foto) {

        $carpeta = __DIR__ . '/img/minimarkets/';

        // Crear la carpeta si no existe
        if (
            !is_dir($carpeta) &&
            !mkdir($carpeta, 0755, true)
        ) {
            throw new RuntimeException(
                'Error al crear carpeta.'
            );
        }

        $destino = $carpeta . $foto[1];

        if (!move_uploaded_file($foto[0], $destino)) {
            throw new RuntimeException(
                'Error al guardar foto.'
            );
        }

        $guardados[] = $destino;

        $imagen = 'img/minimarkets/' . $foto[1];
    }

    // Registrar la solicitud en la base de datos
    $stmt = $conexion->prepare(
        "INSERT INTO solicitudes_minimarket (
            nombre_minimarket,
            nombre_dueno,
            rut_dueno,
            gmail,
            telefono,
            direccion,
            id_zona,
            imagen,
            descripcion,
            id_usuario,
            documento_comercial,
            estado
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente')"
    );

    $stmt->bind_param(
        'ssssssissis',
        $datos['nombre_minimarket'],
        $usuario['nombre'],
        $usuario['rut'],
        $usuario['gmail'],
        $datos['telefono'],
        $datos['direccion'],
        $zona,
        $imagen,
        $datos['descripcion'],
        $id,
        $documento[1]
    );

    $stmt->execute();
    $stmt->close();

    // Confirmar el registro de la solicitud
    $conexion->commit();

    $transaccion = false;

    // Limpiar los datos temporales del formulario
    unset(
        $_SESSION['solicitud_datos'],
        $_SESSION['csrf_solicitud']
    );

    solicitud_volver(
        'exito',
        'Solicitud enviada correctamente. El administrador revisará tu documentación.'
    );

} catch (Throwable $e) {

    // Revertir los cambios si existe una transacción iniciada
    if ($transaccion) {
        $conexion->rollback();
    }

    // Eliminar los archivos guardados si la operación falla
    foreach ($guardados as $archivo) {

        if (is_file($archivo)) {
            unlink($archivo);
        }
    }

    // Registrar el error
    error_log('Solicitud: ' . $e->getMessage());

    solicitud_volver(
        'error',
        $e instanceof DomainException
            ? $e->getMessage()
            : 'No se pudo guardar la solicitud. Intenta nuevamente.'
    );
}