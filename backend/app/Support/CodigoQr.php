<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Generador de códigos QR (modo byte, corrección de errores nivel M, versiones 1 a 10).
 * Sin librerías externas: implementa la norma ISO/IEC 18004 (Reed-Solomon, máscaras e información de formato).
 * Alcanza para enlaces de hasta 213 caracteres, suficiente para el recibo y la verificación de reservas.
 *
 *   CodigoQr::svg('https://...')      → <svg ...>
 *   CodigoQr::dataUri('https://...')  → data:image/svg+xml;base64,... (para <img src>)
 */
class CodigoQr
{
    /** [corrección por bloque, [bloques, datos por bloque], ...] para el nivel M */
    private const BLOQUES = [
        1 => [10, [1, 16]], 2 => [16, [1, 28]], 3 => [26, [1, 44]], 4 => [18, [2, 32]], 5 => [24, [2, 43]],
        6 => [16, [4, 27]], 7 => [18, [4, 31]], 8 => [22, [2, 38], [2, 39]], 9 => [22, [3, 36], [2, 37]], 10 => [26, [4, 43], [1, 44]],
    ];

    /** Nivel H (recupera hasta 30 % del código): permite poner un logo en el centro. Versiones 1 a 14. */
    private const BLOQUES_H = [
        1 => [17, [1, 9]], 2 => [28, [1, 16]], 3 => [22, [2, 13]], 4 => [16, [4, 9]], 5 => [22, [2, 11], [2, 12]],
        6 => [28, [4, 15]], 7 => [26, [4, 13], [1, 14]], 8 => [26, [4, 14], [2, 15]], 9 => [24, [4, 12], [4, 13]], 10 => [28, [6, 15], [2, 16]],
        11 => [24, [3, 12], [8, 13]], 12 => [28, [7, 14], [4, 15]], 13 => [22, [12, 11], [4, 12]], 14 => [24, [11, 12], [5, 13]],
    ];

    private const ALINEACION = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
        11 => [6, 30, 54], 12 => [6, 32, 58], 13 => [6, 34, 62], 14 => [6, 26, 46, 66],
    ];

    private int $version;
    private bool $alto = false;   // nivel H
    private int $tam;
    /** @var array<int, array<int, bool>> [fila][columna] */
    private array $modulos = [];
    /** @var array<int, array<int, bool>> */
    private array $funcion = [];

    public static function svg(string $texto, int $escala = 6, string $color = '#1a110b'): string
    {
        $qr = new self($texto);
        $borde = 4;
        $lado = ($qr->tam + 2 * $borde) * $escala;
        $ruta = '';
        for ($y = 0; $y < $qr->tam; $y++) {
            for ($x = 0; $x < $qr->tam; $x++) {
                if ($qr->modulos[$y][$x]) {
                    $ruta .= 'M'.(($x + $borde) * $escala).','.(($y + $borde) * $escala)."h{$escala}v{$escala}h-{$escala}z";
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$lado.' '.$lado.'" width="'.$lado.'" height="'.$lado.'" shape-rendering="crispEdges">'
            .'<rect width="100%" height="100%" fill="#ffffff"/><path fill="'.$color.'" d="'.$ruta.'"/></svg>';
    }

    public static function dataUri(string $texto, int $escala = 6): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($texto, $escala));
    }

    /** QR plano con nivel H (para pruebas). */
    public static function svgAlto(string $texto, int $escala = 6): string
    {
        $qr = new self($texto, true);
        $ruta = '';
        for ($y = 0; $y < $qr->tam; $y++) {
            for ($x = 0; $x < $qr->tam; $x++) {
                if ($qr->modulos[$y][$x]) {
                    $ruta .= 'M'.(($x + 4) * $escala).','.(($y + 4) * $escala)."h{$escala}v{$escala}h-{$escala}z";
                }
            }
        }
        $lado = ($qr->tam + 8) * $escala;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$lado.' '.$lado.'"><rect width="100%" height="100%" fill="#fff"/><path d="'.$ruta.'"/></svg>';
    }

    /**
     * QR decorado de Folk Cost (funcional): módulos en forma de estrella, ojos en forma de hoja con una estrella
     * de 4 puntas, alineación en círculo y la máscara de diablada al centro. Usa corrección nivel H (30 %),
     * así el logo del centro no impide leerlo.
     */
    public static function svgDecorado(string $texto, ?string $logo = null, string $color = '#6b1414'): string
    {
        $qr = new self($texto, true);
        $t = $qr->tam;
        $m = 10;                 // tamaño de cada módulo en el dibujo
        $borde = 4;              // zona blanca alrededor (la norma pide 4 módulos)
        $rEstrella = 0.62;       // radio de cada estrella (en módulos)
        $kEstrella = 0.55;       // qué tan "gorda" es la estrella
        $lado = ($t + 2 * $borde) * $m;
        $o = fn (int $i) => ($i + $borde) * $m;

        // Zona del logo (centro): ~22 % del ancho, se deja en blanco
        $hueco = (int) round($t * 0.22);
        $hueco += ($t - $hueco) % 2;
        $ini = intdiv($t - $hueco, 2);
        $enLogo = fn ($x, $y) => $logo && $x >= $ini && $x < $ini + $hueco && $y >= $ini && $y < $ini + $hueco;

        // Ojos (esquinas) y patrones de alineación: se dibujan aparte
        $ojos = [[0, 0], [$t - 7, 0], [0, $t - 7]];
        $enOjo = fn ($x, $y) => ($x < 8 && $y < 8) || ($x >= $t - 8 && $y < 8) || ($x < 8 && $y >= $t - 8);
        $centros = [];
        $pos = self::ALINEACION[$qr->version];
        foreach ($pos as $a) {
            foreach ($pos as $b) {
                if (! (($a === 6 && $b === 6) || ($a === 6 && $b === end($pos)) || ($a === end($pos) && $b === 6))) {
                    $centros[] = [$a, $b];
                }
            }
        }
        $enAlineacion = function ($x, $y) use ($centros) {
            foreach ($centros as [$cx, $cy]) {
                if (abs($x - $cx) <= 2 && abs($y - $cy) <= 2) {
                    return true;
                }
            }

            return false;
        };

        // Estrella de 5 puntas que llena casi toda la celda (así el lector la ve como un módulo oscuro)
        $estrella = function (float $cx, float $cy, float $r) use ($kEstrella): string {
            $k = $kEstrella;
            $p = [];
            for ($i = 0; $i < 10; $i++) {
                $ang = -M_PI / 2 + $i * M_PI / 5;
                $rad = $i % 2 ? $r * $k : $r;
                $p[] = round($cx + $rad * cos($ang), 2).','.round($cy + $rad * sin($ang), 2);
            }

            return 'M'.implode('L', $p).'Z';
        };

        // Una sola estrella definida una vez y repetida con <use> (el SVG queda liviano)
        $usos = '';
        for ($y = 0; $y < $t; $y++) {
            for ($x = 0; $x < $t; $x++) {
                if ($qr->modulos[$y][$x] && ! $enOjo($x, $y) && ! $enAlineacion($x, $y) && ! $enLogo($x, $y)) {
                    $usos .= '<use href="#e" x="'.$o($x).'" y="'.$o($y).'"/>';
                }
            }
        }
        $defs = '<defs><path id="e" d="'.$estrella($m / 2, $m / 2 + 0.4, $m * $rEstrella).'"/></defs>';

        // Ojo: hoja (esquinas redondeadas opuestas) + estrella de 4 puntas en el centro
        $hoja = function (float $x, float $y, float $w, float $r): string {
            return "M".($x + $r).",$y H".($x + $w)." V".($y + $w - $r)." Q".($x + $w).",".($y + $w)." ".($x + $w - $r).",".($y + $w)
                ." H$x V".($y + $r)." Q$x,$y ".($x + $r).",$y Z";
        };
        $ojosSvg = '';
        foreach ($ojos as [$ox, $oy]) {
            $x = $o($ox);
            $y = $o($oy);
            $ojosSvg .= '<path fill-rule="evenodd" d="'.$hoja($x, $y, 7 * $m, 3 * $m).' '.$hoja($x + $m, $y + $m, 5 * $m, 2.2 * $m).'"/>';
            $cx = $x + 3.5 * $m;
            $cy = $y + 3.5 * $m;
            // Estrella de 4 puntas bastante llena: el lector necesita ver el centro del ojo casi sólido
            $R = 1.7 * $m;
            $r = 0.9 * $m;
            $ojosSvg .= '<path d="M'.$cx.','.($cy - $R).' Q'.($cx + $r).','.($cy - $r).' '.($cx + $R).','.$cy.' Q'.($cx + $r).','.($cy + $r).' '.$cx.','.($cy + $R)
                .' Q'.($cx - $r).','.($cy + $r).' '.($cx - $R).','.$cy.' Q'.($cx - $r).','.($cy - $r).' '.$cx.','.($cy - $R).'Z"/>';
        }
        // Alineación: anillo + punto
        $alin = '';
        foreach ($centros as [$cx, $cy]) {
            $px = $o($cx) + $m / 2;
            $py = $o($cy) + $m / 2;
            $alin .= '<circle cx="'.$px.'" cy="'.$py.'" r="'.(2 * $m).'" fill="none" stroke-width="'.$m.'" stroke="'.$color.'"/><circle cx="'.$px.'" cy="'.$py.'" r="'.(0.55 * $m).'"/>';
        }

        $logoSvg = '';
        if ($logo) {
            $lx = $o($ini) - $m * 0.3;
            $tamLogo = $hueco * $m + $m * 0.6;
            $logoSvg = '<image href="'.$logo.'" x="'.$lx.'" y="'.$lx.'" width="'.$tamLogo.'" height="'.$tamLogo.'" preserveAspectRatio="xMidYMid meet"/>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$lado.' '.$lado.'" width="'.$lado.'" height="'.$lado.'">'
            .'<rect width="100%" height="100%" rx="'.(2 * $m).'" fill="#ffffff"/>'
            .$defs.'<g fill="'.$color.'">'.$usos.$ojosSvg.$alin.'</g>'.$logoSvg.'</svg>';
    }

    public static function dataUriDecorado(string $texto, ?string $logo = null): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svgDecorado($texto, $logo));
    }

    /** Matriz de módulos (true = oscuro), útil para pruebas. */
    public static function matriz(string $texto): array
    {
        return (new self($texto))->modulos;
    }

    private function __construct(string $texto, bool $alto = false)
    {
        $this->alto = $alto;
        $datos = array_values(unpack('C*', $texto) ?: []);
        $this->version = $this->elegirVersion(count($datos));
        $this->tam = 17 + 4 * $this->version;
        $fila = array_fill(0, $this->tam, false);
        $this->modulos = array_fill(0, $this->tam, $fila);
        $this->funcion = array_fill(0, $this->tam, $fila);

        $this->patronesFijos();
        $this->colocarDatos($this->agregarCorreccion($this->codificar($datos)));

        // Se prueba cada máscara y se queda la de menor penalización
        $mejor = 0;
        $menor = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $this->aplicarMascara($m);
            $this->formato($m);
            $p = $this->penalizacion();
            if ($p < $menor) {
                $menor = $p;
                $mejor = $m;
            }
            $this->aplicarMascara($m); // se deshace (XOR)
        }
        $this->aplicarMascara($mejor);
        $this->formato($mejor);
    }

    private function tabla(): array
    {
        return $this->alto ? self::BLOQUES_H : self::BLOQUES;
    }

    private function capacidad(int $v): int
    {
        $b = $this->tabla()[$v];
        $total = 0;
        foreach (array_slice($b, 1) as [$n, $d]) {
            $total += $n * $d;
        }

        return $total;
    }

    private function elegirVersion(int $bytes): int
    {
        foreach (array_keys($this->tabla()) as $v) {
            $bits = 4 + ($v < 10 ? 8 : 16) + 8 * $bytes;
            if ($bits <= $this->capacidad($v) * 8) {
                return $v;
            }
        }
        throw new InvalidArgumentException('El texto es demasiado largo para el código QR.');
    }

    /** Modo byte + cantidad + datos + terminador + relleno (0xEC, 0x11). */
    private function codificar(array $datos): array
    {
        $bits = [];
        $poner = function (int $valor, int $n) use (&$bits) {
            for ($i = $n - 1; $i >= 0; $i--) {
                $bits[] = ($valor >> $i) & 1;
            }
        };
        $poner(0b0100, 4);
        $poner(count($datos), $this->version < 10 ? 8 : 16);
        foreach ($datos as $b) {
            $poner($b, 8);
        }
        $capacidad = $this->capacidad($this->version) * 8;
        $poner(0, min(4, $capacidad - count($bits)));
        $poner(0, (8 - count($bits) % 8) % 8);
        for ($relleno = 0xEC; count($bits) < $capacidad; $relleno ^= 0xEC ^ 0x11) {
            $poner($relleno, 8);
        }

        $bytes = [];
        foreach (array_chunk($bits, 8) as $octeto) {
            $bytes[] = array_reduce($octeto, fn ($c, $b) => ($c << 1) | $b, 0);
        }

        return $bytes;
    }

    private function agregarCorreccion(array $datos): array
    {
        $b = $this->tabla()[$this->version];
        $grado = $b[0];
        $divisor = $this->divisorRs($grado);
        $bloques = [];
        $pos = 0;
        foreach (array_slice($b, 1) as [$n, $d]) {
            for ($i = 0; $i < $n; $i++) {
                $parte = array_slice($datos, $pos, $d);
                $pos += $d;
                $bloques[] = [$parte, $this->restoRs($parte, $divisor)];
            }
        }

        // Intercalado: primero los datos columna por columna, luego la corrección
        $salida = [];
        $max = max(array_map(fn ($x) => count($x[0]), $bloques));
        for ($i = 0; $i < $max; $i++) {
            foreach ($bloques as [$parte]) {
                if ($i < count($parte)) {
                    $salida[] = $parte[$i];
                }
            }
        }
        for ($i = 0; $i < $grado; $i++) {
            foreach ($bloques as [, $ecc]) {
                $salida[] = $ecc[$i];
            }
        }

        return $salida;
    }

    private static function multiplicar(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    private function divisorRs(int $grado): array
    {
        $r = array_fill(0, $grado, 0);
        $r[$grado - 1] = 1;
        $raiz = 1;
        for ($i = 0; $i < $grado; $i++) {
            for ($j = 0; $j < $grado; $j++) {
                $r[$j] = self::multiplicar($r[$j], $raiz);
                if ($j + 1 < $grado) {
                    $r[$j] ^= $r[$j + 1];
                }
            }
            $raiz = self::multiplicar($raiz, 0x02);
        }

        return $r;
    }

    private function restoRs(array $datos, array $divisor): array
    {
        $r = array_fill(0, count($divisor), 0);
        foreach ($datos as $b) {
            $factor = $b ^ array_shift($r);
            $r[] = 0;
            foreach ($divisor as $i => $coef) {
                $r[$i] ^= self::multiplicar($coef, $factor);
            }
        }

        return $r;
    }

    private function fijar(int $x, int $y, bool $oscuro): void
    {
        $this->modulos[$y][$x] = $oscuro;
        $this->funcion[$y][$x] = true;
    }

    private function patronesFijos(): void
    {
        $t = $this->tam;
        for ($i = 0; $i < $t; $i++) {
            $this->fijar(6, $i, $i % 2 === 0);
            $this->fijar($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$t - 4, 3], [3, $t - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $t && $y >= 0 && $y < $t) {
                        $d = max(abs($dx), abs($dy));
                        $this->fijar($x, $y, $d !== 2 && $d !== 4);
                    }
                }
            }
        }
        $pos = self::ALINEACION[$this->version];
        $n = count($pos);
        foreach ($pos as $i => $cy) {
            foreach ($pos as $j => $cx) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->fijar($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->formato(0); // reserva las zonas de formato
        if ($this->version >= 7) {
            $resto = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $resto = ($resto << 1) ^ (($resto >> 11) * 0x1F25);
            }
            $bits = ($this->version << 12) | $resto;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $t - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->fijar($a, $b, $bit);
                $this->fijar($b, $a, $bit);
            }
        }
    }

    /** Nivel M (00) o H (10) + máscara, con BCH(15,5) y XOR 0x5412. */
    private function formato(int $mascara): void
    {
        $datos = (($this->alto ? 0b10 : 0b00) << 3) | $mascara;
        $resto = $datos;
        for ($i = 0; $i < 10; $i++) {
            $resto = ($resto << 1) ^ (($resto >> 9) * 0x537);
        }
        $bits = (($datos << 10) | $resto) ^ 0x5412;
        $bit = fn ($i) => (($bits >> $i) & 1) === 1;
        $t = $this->tam;
        for ($i = 0; $i <= 5; $i++) {
            $this->fijar(8, $i, $bit($i));
        }
        $this->fijar(8, 7, $bit(6));
        $this->fijar(8, 8, $bit(7));
        $this->fijar(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->fijar(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->fijar($t - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->fijar(8, $t - 15 + $i, $bit($i));
        }
        $this->fijar(8, $t - 8, true);
    }

    private function colocarDatos(array $bytes): void
    {
        $t = $this->tam;
        $total = count($bytes) * 8;
        $i = 0;
        for ($derecha = $t - 1; $derecha >= 1; $derecha -= 2) {
            if ($derecha === 6) {
                $derecha = 5;
            }
            for ($v = 0; $v < $t; $v++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $derecha - $j;
                    $subiendo = (($derecha + 1) & 2) === 0;
                    $y = $subiendo ? $t - 1 - $v : $v;
                    if (! $this->funcion[$y][$x] && $i < $total) {
                        $this->modulos[$y][$x] = (($bytes[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function aplicarMascara(int $m): void
    {
        for ($y = 0; $y < $this->tam; $y++) {
            for ($x = 0; $x < $this->tam; $x++) {
                if ($this->funcion[$y][$x]) {
                    continue;
                }
                $invertir = match ($m) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($invertir) {
                    $this->modulos[$y][$x] = ! $this->modulos[$y][$x];
                }
            }
        }
    }

    /** Reglas de penalización de la norma: rachas, bloques 2×2, patrones tipo buscador y equilibrio. */
    private function penalizacion(): int
    {
        $t = $this->tam;
        $m = $this->modulos;
        $p = 0;
        $lineas = [];
        for ($i = 0; $i < $t; $i++) {
            $lineas[] = $m[$i];
            $lineas[] = array_column($m, $i);
        }
        foreach ($lineas as $l) {
            $racha = 1;
            for ($i = 1; $i <= $t; $i++) {
                if ($i < $t && $l[$i] === $l[$i - 1]) {
                    $racha++;
                } else {
                    if ($racha >= 5) {
                        $p += $racha - 2;
                    }
                    $racha = 1;
                }
            }
            $cadena = implode('', array_map(fn ($b) => $b ? '1' : '0', $l));
            $p += 40 * (substr_count($cadena, '10111010000') + substr_count($cadena, '00001011101'));
        }
        $oscuros = 0;
        for ($y = 0; $y < $t; $y++) {
            for ($x = 0; $x < $t; $x++) {
                $oscuros += $m[$y][$x] ? 1 : 0;
                if ($y < $t - 1 && $x < $t - 1 && $m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        $p += intdiv(abs($oscuros * 20 - $t * $t * 10), $t * $t) * 10;

        return $p;
    }
}
