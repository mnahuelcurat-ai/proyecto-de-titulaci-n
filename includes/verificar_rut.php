
<?php

function normalizarRutValido($rut) {

    // Eliminar puntos, guiones y espacios
    $rut = strtoupper(
        preg_replace('/[.\-\s]/', '', trim($rut))
    );

    // Separar cuerpo y dígito verificador
    if (!preg_match('/^([1-9][0-9]{6,7})([0-9K])$/', $rut, $partes)) {
        return false;
    }

    $cuerpo = $partes[1];
    $digitoIngresado = $partes[2];

    // Calcular dígito verificador mediante módulo 11
    $suma = 0;
    $factor = 2;

    for ($i = strlen($cuerpo) - 1; $i >= 0; $i--) {

        $suma += intval($cuerpo[$i]) * $factor;

        $factor++;

        if ($factor > 7) {
            $factor = 2;
        }
    }

    $resultado = 11 - ($suma % 11);

    if ($resultado == 11) {
        $digitoCalculado = '0';
    } elseif ($resultado == 10) {
        $digitoCalculado = 'K';
    } else {
        $digitoCalculado = (string)$resultado;
    }

    // Comprobar dígito verificador
    if ($digitoIngresado !== $digitoCalculado) {
        return false;
    }

    // Devolver RUT normalizado
    return $cuerpo . '-' . $digitoCalculado;
}
