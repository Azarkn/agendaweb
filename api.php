<?php
/* api.php · P10 · mis eventos en JSON, con filtros q y categoria */

session_start();

// 1 · Lo PRIMERO que sale: la etiqueta "esto es JSON"
header('Content-Type: application/json; charset=utf-8');

// Una sola salida para todas las respuestas: código + JSON + fin
function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

// Si algo falla en la consulta, también se responde en JSON (no texto suelto)
set_exception_handler(function (Throwable $e): void {
    error_log('AgendaWeb API: ' . $e->getMessage());
    responder(500, ['error' => 'No se pudieron cargar los eventos.']);
});

// 2 · Sin sesión no hay datos: 401 = "no sé quién eres"
if (!isset($_SESSION['uid'])) {
    responder(401, ['error' => 'Inicia sesión para consultar tus eventos.']);
}
$usuarioId = (int) $_SESSION['uid'];

// Esta API solo CONSULTA: cualquier otro método se rechaza
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    responder(405, ['error' => 'Método no permitido. Usa GET.']);
}

require __DIR__ . '/conexion.php';

// 3 · Filtros opcionales: lo mismo que el buscador de P9
//     (si llega algo que no es texto, p. ej. ?q[]=x, se ignora)
$q = $_GET['q'] ?? '';
$q = is_string($q) ? mb_substr(trim($q), 0, 60) : '';

$categoria = $_GET['categoria'] ?? '';
$categoria = is_string($categoria) ? trim($categoria) : '';

$condiciones = ['e.usuario_id = ?'];          // SIEMPRE: solo mis eventos
$tipos       = 'i';
$valores     = [$usuarioId];

if ($q !== '') {
    $patron = '%' . addcslashes($q, '%_\\') . '%';
    $condiciones[] = '(e.titulo LIKE ? OR e.descripcion LIKE ?)';
    $tipos      .= 'ss';
    $valores[]   = $patron;
    $valores[]   = $patron;
}
if ($categoria !== '') {
    $condiciones[] = 'e.categoria = ?';       // en tu BD la categoría es texto
    $tipos      .= 's';
    $valores[]   = $categoria;
}

// 4 · Nunca SELECT *: elige las columnas que entregas
$sql = "SELECT e.id, e.titulo, e.fecha,
               TIME_FORMAT(e.hora, '%H:%i') AS hora,
               e.categoria, e.descripcion
          FROM eventos e
         WHERE " . implode(' AND ', $condiciones) . "
         ORDER BY e.fecha, e.hora";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param($tipos, ...$valores);
$stmt->execute();
$eventos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$mysqli->close();

// 5 · Respuesta: datos de contexto + filtros aplicados + el arreglo de eventos
responder(200, [
    'usuario' => $_SESSION['nombre'] ?? '',
    'total'   => count($eventos),
    'filtros' => ['q' => $q, 'categoria' => $categoria],
    'eventos' => $eventos,
]);