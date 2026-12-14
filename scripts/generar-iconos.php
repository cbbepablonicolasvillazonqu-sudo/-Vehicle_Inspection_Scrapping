<?php

/**
 * Genera los archivos de marca de The Underground Auto con GD (sin
 * dependencias externas), a partir del logo original:
 *
 *   public/marca/logo.webp      logo recortado, con el negro hecho transparente
 *   public/marca/logo-og.jpg    1200x630: la imagen que muestra WhatsApp al
 *                               compartir el link del catálogo
 *   public/marca/u.webp         la "U" sola, transparente (baldosa del panel)
 *   public/iconos/*.png         íconos de la PWA: la "U" sobre el negro de marca
 *   public/favicon.ico          favicon de 32 px (un PNG dentro de un .ico)
 *
 * Uso:  php scripts/generar-iconos.php [ruta-del-logo]
 *
 * El logo por defecto es resources/marca/logo-original.jpg, con fondo negro.
 * Cuando el cliente mande el logo transparente (PNG), se reemplaza ese
 * archivo (o se pasa su ruta) y se vuelve a correr: si la imagen ya trae
 * transparencia, no se toca el color.
 */
$raiz = dirname(__DIR__);
$origen = $argv[1] ?? $raiz.'/resources/marca/logo-original.jpg';

// Negro de marca (#0B0B0F): fondo de los íconos.
const FONDO = [11, 11, 15];

// Zona de la "U" en el logo original de 1344x896 (x, y, ancho, alto). Dentro
// de esa zona se recorta al contenido; si cambia el logo hay que revisarla.
// La U termina en x=222 y la "n" empieza en x=232.
const ZONA_U = [30, 195, 201, 410];

// Tramo de la línea morada (y su resplandor) que pasa bajo la U (x1, y1, x2,
// y2): se borra antes de recortar la letra. La U no llega ahí: con x >= 200
// termina en y=556.
const LINEA_BAJO_U = [200, 560, 231, 600];

// Desde esta x hasta el borde de la zona solo hay resplandor: se desvanece
// para que el recorte no deje un corte recto.
const DESVANECER_U_DESDE = 223;

if (! is_file($origen)) {
    fwrite(STDERR, "No existe el logo: {$origen}".PHP_EOL);
    exit(1);
}

foreach (['/public/marca', '/public/iconos'] as $carpeta) {
    if (! is_dir($raiz.$carpeta)) {
        mkdir($raiz.$carpeta, 0775, true);
    }
}

/** Abre JPG, PNG o WebP como imagen truecolor con canal alfa. */
function abrir(string $ruta): GdImage
{
    $imagen = imagecreatefromstring((string) file_get_contents($ruta));

    if ($imagen === false) {
        fwrite(STDERR, "No se pudo leer la imagen: {$ruta}".PHP_EOL);
        exit(1);
    }

    if (! imageistruecolor($imagen)) {
        imagepalettetotruecolor($imagen);
    }

    imagealphablending($imagen, false);
    imagesavealpha($imagen, true);

    return $imagen;
}

/** ¿La imagen ya trae píxeles transparentes? (un PNG del cliente) */
function tieneTransparencia(GdImage $imagen): bool
{
    $ancho = imagesx($imagen);
    $alto = imagesy($imagen);

    for ($y = 0; $y < $alto; $y += 4) {
        for ($x = 0; $x < $ancho; $x += 4) {
            if ((imagecolorat($imagen, $x, $y) >> 24) & 0x7F) {
                return true;
            }
        }
    }

    return false;
}

/**
 * El negro pasa a transparente sin cambiar cómo se ve sobre fondo oscuro:
 * cada píxel queda con alfa = su canal más brillante y el color se aclara en
 * la misma proporción. Sobre negro el resultado es idéntico al original; el
 * resplandor morado queda semitransparente. Los casi negros (ruido del JPG)
 * quedan del todo transparentes.
 */
function negroATransparente(GdImage $imagen): GdImage
{
    $ancho = imagesx($imagen);
    $alto = imagesy($imagen);
    $salida = imagecreatetruecolor($ancho, $alto);
    imagealphablending($salida, false);
    imagesavealpha($salida, true);

    for ($y = 0; $y < $alto; $y++) {
        for ($x = 0; $x < $ancho; $x++) {
            $c = imagecolorat($imagen, $x, $y);
            $r = ($c >> 16) & 0xFF;
            $g = ($c >> 8) & 0xFF;
            $b = $c & 0xFF;

            $brillo = max($r, $g, $b);
            $a = $brillo <= 10 ? 0 : (int) round(($brillo - 10) * 255 / 245);

            if ($a === 0) {
                imagesetpixel($salida, $x, $y, imagecolorallocatealpha($salida, 0, 0, 0, 127));

                continue;
            }

            $f = 255 / $brillo;
            imagesetpixel($salida, $x, $y, imagecolorallocatealpha(
                $salida,
                min(255, (int) round($r * $f)),
                min(255, (int) round($g * $f)),
                min(255, (int) round($b * $f)),
                127 - (int) round($a * 127 / 255),
            ));
        }
    }

    return $salida;
}

/**
 * Caja del contenido visible (alfa por encima de un umbral) dentro de una
 * zona: [x, y, ancho, alto].
 *
 * @param  array{0:int,1:int,2:int,3:int}|null  $zona
 * @return array{0:int,1:int,2:int,3:int}
 */
function cajaVisible(GdImage $imagen, ?array $zona = null, int $margen = 6): array
{
    [$zx, $zy, $zw, $zh] = $zona ?? [0, 0, imagesx($imagen), imagesy($imagen)];
    $minX = PHP_INT_MAX;
    $minY = PHP_INT_MAX;
    $maxX = -1;
    $maxY = -1;

    for ($y = $zy; $y < $zy + $zh; $y++) {
        for ($x = $zx; $x < $zx + $zw; $x++) {
            $alfa = 127 - ((imagecolorat($imagen, $x, $y) >> 24) & 0x7F);

            if ($alfa > 40) {
                $minX = min($minX, $x);
                $minY = min($minY, $y);
                $maxX = max($maxX, $x);
                $maxY = max($maxY, $y);
            }
        }
    }

    if ($maxX < 0) {
        return [$zx, $zy, $zw, $zh];
    }

    $x = max(0, $minX - $margen);
    $y = max(0, $minY - $margen);

    return [
        $x,
        $y,
        min(imagesx($imagen), $maxX + $margen + 1) - $x,
        min(imagesy($imagen), $maxY + $margen + 1) - $y,
    ];
}

/** Recorta y escala conservando el alfa. */
function recortar(GdImage $imagen, array $caja, int $ancho, int $alto): GdImage
{
    $salida = imagecreatetruecolor($ancho, $alto);
    imagealphablending($salida, false);
    imagesavealpha($salida, true);
    imagefill($salida, 0, 0, imagecolorallocatealpha($salida, 0, 0, 0, 127));
    imagecopyresampled($salida, $imagen, 0, 0, $caja[0], $caja[1], $ancho, $alto, $caja[2], $caja[3]);

    return $salida;
}

/** Lienzo opaco con el negro de marca y la imagen centrada encima. */
function sobreFondo(GdImage $imagen, int $ancho, int $alto, float $ocupa): GdImage
{
    $lienzo = imagecreatetruecolor($ancho, $alto);
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, ...FONDO));
    imagealphablending($lienzo, true);

    $escala = min($ancho * $ocupa / imagesx($imagen), $alto * $ocupa / imagesy($imagen));
    $w = (int) round(imagesx($imagen) * $escala);
    $h = (int) round(imagesy($imagen) * $escala);

    imagecopyresampled(
        $lienzo, $imagen,
        (int) (($ancho - $w) / 2), (int) (($alto - $h) / 2),
        0, 0, $w, $h, imagesx($imagen), imagesy($imagen),
    );

    return $lienzo;
}

function guardarWebp(GdImage $imagen, string $ruta, int $calidad = 90): void
{
    imagesavealpha($imagen, true);
    imagewebp($imagen, $ruta, $calidad);
    echo str_replace('\\', '/', $ruta).' ('.imagesx($imagen).'x'.imagesy($imagen).')'.PHP_EOL;
}

function guardarPng(GdImage $imagen, string $ruta): void
{
    imagepng($imagen, $ruta, 9);
    echo str_replace('\\', '/', $ruta).' ('.imagesx($imagen).'x'.imagesy($imagen).')'.PHP_EOL;
}

/** Un .ico con un PNG adentro (lo aceptan todos los navegadores actuales). */
function guardarIco(GdImage $imagen, string $ruta): void
{
    ob_start();
    imagepng($imagen, null, 9);
    $png = (string) ob_get_clean();

    $tamano = imagesx($imagen);
    $ico = pack('vvv', 0, 1, 1)
        .pack('CCCCvvVV', $tamano, $tamano, 0, 0, 1, 32, strlen($png), 22)
        .$png;

    file_put_contents($ruta, $ico);
    echo str_replace('\\', '/', $ruta).' ('.$tamano.'x'.$tamano.')'.PHP_EOL;
}

// ---------------------------------------------------------------------------

$original = abrir($origen);
$logo = tieneTransparencia($original) ? $original : negroATransparente($original);

// Logo completo, recortado a su contenido. 960 px de ancho alcanza para el
// encabezado y el login en pantallas de alta densidad.
$caja = cajaVisible($logo, null, 12);
$ancho = min(960, $caja[2]);
$logoRecortado = recortar($logo, $caja, $ancho, (int) round($caja[3] * $ancho / $caja[2]));
guardarWebp($logoRecortado, $raiz.'/public/marca/logo.webp');

// Vista previa para compartir (og:image): JPEG, que WhatsApp siempre muestra.
$og = sobreFondo($logoRecortado, 1200, 630, 0.82);
imagejpeg($og, $raiz.'/public/marca/logo-og.jpg', 88);
echo str_replace('\\', '/', $raiz.'/public/marca/logo-og.jpg').' (1200x630)'.PHP_EOL;

// La "U" sola: íconos y baldosa del panel. Con el logo original se borra la
// línea morada que pasa por debajo; un logo nuevo puede no tenerla en el
// mismo lugar, así que solo se borra si el tamaño es el del original.
$soloU = recortar($logo, [0, 0, imagesx($logo), imagesy($logo)], imagesx($logo), imagesy($logo));

if (imagesx($soloU) === 1344 && imagesy($soloU) === 896) {
    [$x1, $y1, $x2, $y2] = LINEA_BAJO_U;
    imagefilledrectangle($soloU, $x1, $y1, $x2, $y2, imagecolorallocatealpha($soloU, 0, 0, 0, 127));

    // Desvanecido lineal del resplandor hasta el borde derecho de la zona.
    $finZona = ZONA_U[0] + ZONA_U[2];

    for ($x = DESVANECER_U_DESDE; $x < $finZona; $x++) {
        $queda = ($finZona - $x) / ($finZona - DESVANECER_U_DESDE + 1);

        for ($y = ZONA_U[1]; $y < ZONA_U[1] + ZONA_U[3]; $y++) {
            $c = imagecolorat($soloU, $x, $y);
            $alfa = 127 - (($c >> 24) & 0x7F);
            $nuevo = 127 - (int) round($alfa * $queda);
            imagesetpixel($soloU, $x, $y, ($c & 0xFFFFFF) | ($nuevo << 24));
        }
    }
}

$cajaU = cajaVisible($soloU, ZONA_U, 4);
$altoU = min(384, $cajaU[3]);
$u = recortar($soloU, $cajaU, (int) round($cajaU[2] * $altoU / $cajaU[3]), $altoU);
guardarWebp($u, $raiz.'/public/marca/u.webp');

$iconos = [
    ['icono-192.png', 192, 0.78],
    ['icono-512.png', 512, 0.78],
    // Maskable: el sistema recorta en círculo; el contenido va en el 60 % central.
    ['icono-512-maskable.png', 512, 0.56],
    ['apple-touch-icon.png', 180, 0.74],
    ['favicon-32.png', 32, 0.92],
];

foreach ($iconos as [$archivo, $tamano, $ocupa]) {
    guardarPng(sobreFondo($u, $tamano, $tamano, $ocupa), $raiz.'/public/iconos/'.$archivo);
}

guardarIco(sobreFondo($u, 32, 32, 0.92), $raiz.'/public/favicon.ico');

echo 'Listo.'.PHP_EOL;
