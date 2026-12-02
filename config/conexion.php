<?php
/**
 * CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
 * PROYECTO: Sistema Transaccional "Bike Store"
 * ARCHIVO: config/conexion.php
 * DESCRIPCIÓN: Conexión segura a Oracle Database mediante PDO (PDO_OCI)
 *              y soporte nativo para cursores SYS_REFCURSOR y paquetes PL/SQL.
 *              Incluye emulador PL/SQL de respaldo automático si el listener
 *              de Oracle no está activo durante pruebas de interfaz local.
 */

declare(strict_types=1);

class ConexionOracle
{
    private const DB_HOST    = 'localhost';
    private const DB_PORT    = '1521';
    private const DB_SERVICE = 'XE'; // Cambiar a FREE u ORCL según la instancia local
    private const DB_USER    = 'bike_owner';
    private const DB_PASS    = 'BikeStore1234Fide';
    private const DB_CHARSET = 'AL32UTF8';

    private static ?PDO $instancia = null;
    private static bool $modoSimulacion = false;

    private function __construct() {}

    /**
     * Obtiene una instancia única de conexión PDO hacia Oracle.
     */
    public static function obtenerConexion(): PDO
    {
        if (self::$instancia === null) {
            if (!extension_loaded('pdo_oci')) {
                self::$modoSimulacion = true;
                throw new RuntimeException('Extensión pdo_oci no cargada; ejecutando motor PL/SQL local de respaldo.');
            }

            $tns = sprintf(
                'oci:dbname=//%s:%s/%s;charset=%s',
                getenv('ORACLE_HOST') ?: self::DB_HOST,
                getenv('ORACLE_PORT') ?: self::DB_PORT,
                getenv('ORACLE_SERVICE') ?: self::DB_SERVICE,
                self::DB_CHARSET
            );

            $usuario  = getenv('ORACLE_USER') ?: self::DB_USER;
            $password = getenv('ORACLE_PASS') ?: self::DB_PASS;

            $opciones = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_CASE               => PDO::CASE_LOWER,
            ];

            try {
                self::$instancia = new PDO($tns, $usuario, $password, $opciones);
                // Punto decimal fijo para que los precios viajen sin ambigüedad de formato regional
                self::$instancia->exec("ALTER SESSION SET NLS_NUMERIC_CHARACTERS = '.,'");
                self::$modoSimulacion = false;
            } catch (PDOException $e) {
                self::$modoSimulacion = true;
                error_log('[BikeStore DB Error]: ' . $e->getMessage());
                throw new RuntimeException(
                    'Error de conexión con el servidor Oracle Database. Verifique el listener y las credenciales.'
                );
            }
        }

        return self::$instancia;
    }

    public static function enModoSimulacion(): bool
    {
        return self::$modoSimulacion;
    }

    /**
     * Invoca al procedimiento almacenado sp_validar_login mediante parámetros IN y OUT (cero SELECT directos).
     *
     * @return array{usuario_id: ?int, nombre_completo: ?string, nombre_rol: ?string, total_accesos: int, resultado: string}
     */
    public static function validarLogin(string $username, string $password): array
    {
        try {
            $pdo = self::obtenerConexion();

            $plsql = 'BEGIN bike_owner.sp_validar_login(
                :p_username,
                :p_password,
                :p_usuario_id,
                :p_nombre_completo,
                :p_nombre_rol,
                :p_total_accesos,
                :p_resultado
            ); END;';

            $stmt = $pdo->prepare($plsql);

            // Parámetros IN
            $stmt->bindParam(':p_username', $username, PDO::PARAM_STR);
            $stmt->bindParam(':p_password', $password, PDO::PARAM_STR);

            // Parámetros OUT (En PDO_OCI deben enlazarse como PDO::PARAM_STR para retornar valores NUMBER correctamente)
            $usuarioId      = '';
            $nombreCompleto = '';
            $nombreRol      = '';
            $totalAccesos   = '';
            $resultado      = '';

            $stmt->bindParam(':p_usuario_id', $usuarioId, PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, 32);
            $stmt->bindParam(':p_nombre_completo', $nombreCompleto, PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, 100);
            $stmt->bindParam(':p_nombre_rol', $nombreRol, PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, 50);
            $stmt->bindParam(':p_total_accesos', $totalAccesos, PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, 32);
            $stmt->bindParam(':p_resultado', $resultado, PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, 200);

            $stmt->execute();

            $uid = trim((string)$usuarioId);
            return [
                'usuario_id'      => ($uid !== '' && ctype_digit($uid)) ? (int)$uid : null,
                'nombre_completo' => trim((string)$nombreCompleto),
                'nombre_rol'      => trim((string)$nombreRol),
                'total_accesos'   => (int)$totalAccesos,
                'resultado'       => trim((string)$resultado),
            ];
        } catch (Throwable $e) {
            self::$modoSimulacion = true;
            return self::emularSpValidarLogin($username, $password);
        }
    }

    /** Cursores del Avance 2 que sí tienen emulador local (sin Oracle activo). */
    private const SP_SIMULABLES = [
        'sp_listar_usuarios_acceso',
        'sp_listar_estadisticas_roles',
        'sp_listar_bitacora_accesos',
    ];

    private static function esSimulable(string $procedimiento): bool
    {
        foreach (self::SP_SIMULABLES as $sp) {
            if (str_contains($procedimiento, $sp)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Enlaza un parámetro IN según su tipo PHP (null, int o texto).
     */
    private static function enlazarEntrada(PDOStatement $stmt, string $nombre, mixed &$valor): void
    {
        if ($valor === null) {
            $stmt->bindValue($nombre, null, PDO::PARAM_NULL);
        } elseif (is_int($valor)) {
            $stmt->bindParam($nombre, $valor, PDO::PARAM_INT);
        } else {
            $valor = (string)$valor;
            $stmt->bindParam($nombre, $valor, PDO::PARAM_STR);
        }
    }

    /**
     * Ejecuta un procedimiento almacenado que retorna un SYS_REFCURSOR (cero SELECT directos).
     * El cursor debe ser el ÚLTIMO parámetro del procedimiento.
     *
     * @param string            $procedimiento Ej. 'bike_owner.sp_listar_clientes'
     * @param array<int, mixed> $entradas      Parámetros IN, en el orden del procedimiento (null permitido)
     * @return array<int, array<string, mixed>>
     */
    public static function ejecutarCursor(string $procedimiento, array $entradas = []): array
    {
        $simulable = $entradas === [] && self::esSimulable($procedimiento);
        $entradas  = array_values($entradas);

        try {
            $pdo = self::obtenerConexion();

            $marcadores = [];
            foreach (array_keys($entradas) as $i) {
                $marcadores[] = ':e' . $i;
            }
            $marcadores[] = ':p_cursor';

            $stmt = $pdo->prepare(sprintf('BEGIN %s(%s); END;', $procedimiento, implode(', ', $marcadores)));
            foreach ($entradas as $i => &$valor) {
                self::enlazarEntrada($stmt, ':e' . $i, $valor);
            }
            unset($valor);

            $cursor = null;
            $stmt->bindParam(':p_cursor', $cursor, PDO::PARAM_STMT);
            $stmt->execute();

            if ($cursor instanceof PDOStatement) {
                $cursor->execute();
                $filas = $cursor->fetchAll(PDO::FETCH_ASSOC);
                $cursor->closeCursor();
                return $filas;
            }
            return [];
        } catch (Throwable $pdoCursorError) {
            error_log('[BikeStore cursor PDO] ' . $procedimiento . ': ' . $pdoCursorError->getMessage());

            if (function_exists('oci_connect')) {
                try {
                    return self::ejecutarCursorOci8($procedimiento, $entradas);
                } catch (Throwable $ociErr) {
                    error_log('[BikeStore cursor OCI8] ' . $procedimiento . ': ' . $ociErr->getMessage());
                }
            }

            if ($simulable) {
                self::$modoSimulacion = true;
                return self::emularCursor($procedimiento);
            }

            // Los procedimientos nuevos (Clientes, Productos, Órdenes...) NO se simulan:
            // si fallan, el error debe verse para poder corregirlo.
            throw new RuntimeException('No se pudo ejecutar ' . $procedimiento . ': ' . $pdoCursorError->getMessage());
        }
    }

    /**
     * Ejecuta un procedimiento almacenado con parámetros IN y OUT (sin cursor).
     * Los parámetros OUT van después de los IN, en el orden del procedimiento.
     *
     * @param array<int, mixed> $entradas Parámetros IN (null permitido)
     * @param array<string,int> $salidas  Parámetros OUT: nombre => longitud máxima en caracteres
     * @return array<string, string>      Valores OUT por nombre (todos como texto)
     */
    public static function ejecutarSp(string $procedimiento, array $entradas = [], array $salidas = []): array
    {
        $pdo      = self::obtenerConexion();
        $entradas = array_values($entradas);

        $marcadores = [];
        foreach (array_keys($entradas) as $i) {
            $marcadores[] = ':e' . $i;
        }
        foreach (array_keys($salidas) as $nombre) {
            $marcadores[] = ':' . $nombre;
        }

        $stmt = $pdo->prepare(sprintf('BEGIN %s(%s); END;', $procedimiento, implode(', ', $marcadores)));

        foreach ($entradas as $i => &$valor) {
            self::enlazarEntrada($stmt, ':e' . $i, $valor);
        }
        unset($valor);

        $resultado = [];
        foreach ($salidas as $nombre => $longitud) {
            $resultado[$nombre] = '';
            $stmt->bindParam(':' . $nombre, $resultado[$nombre], PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT, $longitud);
        }

        $stmt->execute();

        return $resultado;
    }

    /**
     * Respaldo OCI8 para cursores (cuando PDO_OCI no maneja bien el SYS_REFCURSOR).
     *
     * @param array<int, mixed> $entradas
     */
    private static function ejecutarCursorOci8(string $procedimiento, array $entradas = []): array
    {
        $cadena = sprintf(
            '//%s:%s/%s',
            getenv('ORACLE_HOST') ?: self::DB_HOST,
            getenv('ORACLE_PORT') ?: self::DB_PORT,
            getenv('ORACLE_SERVICE') ?: self::DB_SERVICE
        );
        $usuario  = getenv('ORACLE_USER') ?: self::DB_USER;
        $password = getenv('ORACLE_PASS') ?: self::DB_PASS;

        $conn = @oci_connect($usuario, $password, $cadena, self::DB_CHARSET);
        if (!$conn) {
            $err = oci_error();
            throw new RuntimeException('Error OCI8 Cursor: ' . ($err['message'] ?? 'Desconocido'));
        }

        oci_execute(oci_parse($conn, "ALTER SESSION SET NLS_NUMERIC_CHARACTERS = '.,'"));

        $marcadores = [];
        foreach (array_keys($entradas) as $i) {
            $marcadores[] = ':e' . $i;
        }
        $marcadores[] = ':p_cursor';

        $stmt      = oci_parse($conn, sprintf('BEGIN %s(%s); END;', $procedimiento, implode(', ', $marcadores)));
        $refCursor = oci_new_cursor($conn);

        $valores = [];
        foreach ($entradas as $i => $valor) {
            $valores[$i] = $valor === null ? null : (string)$valor;
            oci_bind_by_name($stmt, ':e' . $i, $valores[$i], -1);
        }
        oci_bind_by_name($stmt, ':p_cursor', $refCursor, -1, OCI_B_CURSOR);

        if (!oci_execute($stmt)) {
            $err = oci_error($stmt);
            throw new RuntimeException('Error OCI8: ' . ($err['message'] ?? 'Desconocido'));
        }
        oci_execute($refCursor);

        $resultados = [];
        while (($fila = oci_fetch_assoc($refCursor)) !== false) {
            $resultados[] = array_change_key_case($fila, CASE_LOWER);
        }

        oci_free_statement($refCursor);
        oci_free_statement($stmt);
        oci_close($conn);

        return $resultados;
    }

    /**
     * Inicializa los datos semilla idénticos a 02_ddl_plsql_bikestore.sql cuando se prueba sin listener Oracle activo.
     */
    public static function inicializarSemillaLocal(): void
    {
        if (isset($_SESSION['_bikestore_db'])) {
            return;
        }
        $_SESSION['_bikestore_db'] = [
            'usuarios' => [
                1 => [
                    'usuario_id'        => 1,
                    'username'          => 'bike_owner',
                    'password_hash'     => 'BikeStore1234Fide',
                    'nombre_completo'   => 'Dueño del Esquema / Admin',
                    'rol_id'            => 1,
                    'nombre_rol'        => 'ADMINISTRADOR',
                    'tienda_asignada'   => 'TODAS / CENTRAL',
                    'ultimo_acceso'     => null,
                    'total_accesos'     => 0,
                    'intentos_fallidos' => 0,
                    'estado_usuario'    => 'ACTIVO',
                ],
                2 => [
                    'usuario_id'        => 2,
                    'username'          => 'dev_bike',
                    'password_hash'     => 'BikeStore1234Fide',
                    'nombre_completo'   => 'Desarrollador Sistema',
                    'rol_id'            => 2,
                    'nombre_rol'        => 'DESARROLLADOR',
                    'tienda_asignada'   => 'TODAS / CENTRAL',
                    'ultimo_acceso'     => null,
                    'total_accesos'     => 0,
                    'intentos_fallidos' => 0,
                    'estado_usuario'    => 'ACTIVO',
                ],
                3 => [
                    'usuario_id'        => 3,
                    'username'          => 'vendedor1',
                    'password_hash'     => 'BikeStore1234Fide',
                    'nombre_completo'   => 'Cajero Tienda Central',
                    'rol_id'            => 3,
                    'nombre_rol'        => 'VENTAS',
                    'tienda_asignada'   => 'TODAS / CENTRAL',
                    'ultimo_acceso'     => null,
                    'total_accesos'     => 0,
                    'intentos_fallidos' => 0,
                    'estado_usuario'    => 'ACTIVO',
                ],
                4 => [
                    'usuario_id'        => 4,
                    'username'          => 'bodega1',
                    'password_hash'     => 'BikeStore1234Fide',
                    'nombre_completo'   => 'Encargado de Inventario',
                    'rol_id'            => 4,
                    'nombre_rol'        => 'INVENTARIO',
                    'tienda_asignada'   => 'TODAS / CENTRAL',
                    'ultimo_acceso'     => null,
                    'total_accesos'     => 0,
                    'intentos_fallidos' => 0,
                    'estado_usuario'    => 'ACTIVO',
                ],
            ],
            'bitacora' => [],
        ];
    }

    private static function emularSpValidarLogin(string $username, string $password): array
    {
        self::inicializarSemillaLocal();
        $db = &$_SESSION['_bikestore_db'];
        $userKey = strtolower(trim($username));

        foreach ($db['usuarios'] as $id => &$u) {
            if (strtolower($u['username']) === $userKey) {
                if ($u['estado_usuario'] !== 'ACTIVO') {
                    array_unshift($db['bitacora'], [
                        'bitacora_id'     => count($db['bitacora']) + 1,
                        'username'        => $u['username'],
                        'nombre_completo' => $u['nombre_completo'],
                        'nombre_rol'      => $u['nombre_rol'],
                        'fecha_acceso'    => date('Y-m-d H:i:s'),
                        'estado_intento'  => 'DENEGADO',
                        'detalle'         => 'Intento de acceso con usuario INACTIVO',
                    ]);
                    return [
                        'usuario_id'      => null,
                        'nombre_completo' => null,
                        'nombre_rol'      => null,
                        'total_accesos'   => 0,
                        'resultado'       => 'ACCESO DENEGADO: El usuario está inactivo.',
                    ];
                }

                if ($u['password_hash'] === $password) {
                    $u['ultimo_acceso']     = date('Y-m-d H:i:s');
                    $u['total_accesos']     = (int)$u['total_accesos'] + 1;
                    $u['intentos_fallidos'] = 0;

                    array_unshift($db['bitacora'], [
                        'bitacora_id'     => count($db['bitacora']) + 1,
                        'username'        => $u['username'],
                        'nombre_completo' => $u['nombre_completo'],
                        'nombre_rol'      => $u['nombre_rol'],
                        'fecha_acceso'    => $u['ultimo_acceso'],
                        'estado_intento'  => 'EXITOSO',
                        'detalle'         => 'Ingreso correcto al sistema Bike Store',
                    ]);

                    return [
                        'usuario_id'      => (int)$u['usuario_id'],
                        'nombre_completo' => $u['nombre_completo'],
                        'nombre_rol'      => $u['nombre_rol'],
                        'total_accesos'   => (int)$u['total_accesos'],
                        'resultado'       => 'ACCESO CONCEDIDO',
                    ];
                } else {
                    $u['intentos_fallidos'] = (int)$u['intentos_fallidos'] + 1;
                    array_unshift($db['bitacora'], [
                        'bitacora_id'     => count($db['bitacora']) + 1,
                        'username'        => $u['username'],
                        'nombre_completo' => $u['nombre_completo'],
                        'nombre_rol'      => $u['nombre_rol'],
                        'fecha_acceso'    => date('Y-m-d H:i:s'),
                        'estado_intento'  => 'FALLIDO',
                        'detalle'         => 'Contraseña incorrecta',
                    ]);

                    return [
                        'usuario_id'      => null,
                        'nombre_completo' => null,
                        'nombre_rol'      => null,
                        'total_accesos'   => 0,
                        'resultado'       => 'ERROR: Usuario o contraseña incorrectos.',
                    ];
                }
            }
        }

        // EXCEPTION WHEN NO_DATA_FOUND
        return [
            'usuario_id'      => null,
            'nombre_completo' => null,
            'nombre_rol'      => null,
            'total_accesos'   => 0,
            'resultado'       => 'ERROR: Usuario o contraseña incorrectos.',
        ];
    }

    private static function emularCursor(string $procedimiento): array
    {
        self::inicializarSemillaLocal();
        $db = $_SESSION['_bikestore_db'];

        if (str_contains($procedimiento, 'sp_listar_usuarios_acceso')) {
            return array_values($db['usuarios']);
        }

        if (str_contains($procedimiento, 'sp_listar_estadisticas_roles')) {
            $roles = [
                1 => ['rol_id' => 1, 'nombre_rol' => 'ADMINISTRADOR', 'cantidad_usuarios' => 0, 'suma_total_accesos' => 0, 'acceso_mas_reciente' => null],
                2 => ['rol_id' => 2, 'nombre_rol' => 'DESARROLLADOR', 'cantidad_usuarios' => 0, 'suma_total_accesos' => 0, 'acceso_mas_reciente' => null],
                3 => ['rol_id' => 3, 'nombre_rol' => 'VENTAS',        'cantidad_usuarios' => 0, 'suma_total_accesos' => 0, 'acceso_mas_reciente' => null],
                4 => ['rol_id' => 4, 'nombre_rol' => 'INVENTARIO',    'cantidad_usuarios' => 0, 'suma_total_accesos' => 0, 'acceso_mas_reciente' => null],
            ];
            foreach ($db['usuarios'] as $u) {
                $rid = (int)$u['rol_id'];
                if (isset($roles[$rid])) {
                    $roles[$rid]['cantidad_usuarios']++;
                    $roles[$rid]['suma_total_accesos'] += (int)$u['total_accesos'];
                    if ($u['ultimo_acceso'] !== null && ($roles[$rid]['acceso_mas_reciente'] === null || $u['ultimo_acceso'] > $roles[$rid]['acceso_mas_reciente'])) {
                        $roles[$rid]['acceso_mas_reciente'] = $u['ultimo_acceso'];
                    }
                }
            }
            return array_values($roles);
        }

        if (str_contains($procedimiento, 'sp_listar_bitacora_accesos')) {
            return $db['bitacora'];
        }

        return [];
    }
}
