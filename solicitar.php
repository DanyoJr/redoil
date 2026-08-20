<?php
// ============================================================
//  ReOil – API: Registrar Solicitação de Coleta
//  Recebe JSON do formulário e salva no banco de dados
// ============================================================

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Bloqueia métodos que não sejam POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
    exit;
}

require_once __DIR__ . '/config/db.php';

// ── Lê e valida o corpo JSON ────────────────────────────────
$body = file_get_contents('php://input');
$data = json_decode($body, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Dados inválidos.']);
    exit;
}

// ── Funções auxiliares ──────────────────────────────────────
function limpar(string $v): string {
    return trim(htmlspecialchars(strip_tags($v), ENT_QUOTES, 'UTF-8'));
}

function validarCPF(string $cpf): bool {
    $cpf = preg_replace('/\D/', '', $cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) return false;
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) $soma += $cpf[$i] * ($t + 1 - $i);
        $d = ((10 * $soma) % 11) % 10;
        if ($cpf[$t] != $d) return false;
    }
    return true;
}

function gerarProtocolo(): string {
    return 'REO-' . strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
}

// ── Sanitização ─────────────────────────────────────────────
$nome       = limpar($data['nome']       ?? '');
$cpf        = preg_replace('/\D/', '', $data['cpf'] ?? '');
$email      = filter_var(trim($data['email'] ?? ''), FILTER_SANITIZE_EMAIL);
$telefone   = limpar($data['telefone']   ?? '');
$tipo       = limpar($data['tipo']       ?? '');
$empresa    = limpar($data['empresa']    ?? '');

$cep        = preg_replace('/\D/', '', $data['cep'] ?? '');
$rua        = limpar($data['rua']        ?? '');
$numero     = limpar($data['numero']     ?? '');
$complemento = limpar($data['complemento'] ?? '');
$bairro     = limpar($data['bairro']     ?? '');
$cidade     = limpar($data['cidade']     ?? '');

$quantidade = limpar($data['quantidade'] ?? '');
$dataColeta = limpar($data['data']       ?? '');
$periodo    = limpar($data['periodo']    ?? '');
$obs        = limpar($data['obs']        ?? '');

// ── Validações server-side ──────────────────────────────────
$erros = [];

if (empty($nome) || count(explode(' ', $nome)) < 2)
    $erros[] = 'Nome completo inválido.';

if (!validarCPF($cpf))
    $erros[] = 'CPF inválido.';

if (!filter_var($email, FILTER_VALIDATE_EMAIL))
    $erros[] = 'E-mail inválido.';

$telNumeros = preg_replace('/\D/', '', $telefone);
if (strlen($telNumeros) < 10)
    $erros[] = 'Telefone inválido.';

$tiposValidos = ['residencial','comercial','industrial','condominio'];
if (!in_array($tipo, $tiposValidos))
    $erros[] = 'Tipo de cliente inválido.';

if (strlen($cep) !== 8)
    $erros[] = 'CEP inválido.';

foreach (['rua' => $rua, 'numero' => $numero, 'bairro' => $bairro, 'cidade' => $cidade] as $campo => $val) {
    if (empty($val)) $erros[] = "Campo '$campo' obrigatório.";
}

$quantidadesValidas = ['menos2','2a5','5a10','10a20','mais20'];
if (!in_array($quantidade, $quantidadesValidas))
    $erros[] = 'Quantidade inválida.';

if (empty($dataColeta) || strtotime($dataColeta) < strtotime('tomorrow'))
    $erros[] = 'Data de coleta deve ser a partir de amanhã.';

$periodosValidos = ['manha','tarde','noite',''];
if (!in_array($periodo, $periodosValidos))
    $erros[] = 'Período inválido.';

if (!empty($erros)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'errors' => $erros]);
    exit;
}

// ── Persistência no banco ───────────────────────────────────
$conn = getConnection();

try {
    $conn->begin_transaction();

    // 1. Verifica se CPF já existe; se sim, reutiliza o cliente
    $cpfFormatado = preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $cpf);

    $stmt = $conn->prepare('SELECT id FROM clientes WHERE cpf = ?');
    $stmt->bind_param('s', $cpfFormatado);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    if ($result->num_rows > 0) {
        $clienteId = $result->fetch_assoc()['id'];

        // Atualiza dados básicos
        $stmt = $conn->prepare('UPDATE clientes SET nome=?, email=?, telefone=?, tipo=?, empresa=? WHERE id=?');
        $emp = $empresa ?: null;
        $stmt->bind_param('sssssj', $nome, $email, $telefone, $tipo, $emp, $clienteId);
        $stmt->execute();
        $stmt->close();
    } else {
        // Insere novo cliente
        $stmt = $conn->prepare('INSERT INTO clientes (nome, cpf, email, telefone, tipo, empresa) VALUES (?,?,?,?,?,?)');
        $emp = $empresa ?: null;
        $stmt->bind_param('ssssss', $nome, $cpfFormatado, $email, $telefone, $tipo, $emp);
        $stmt->execute();
        $clienteId = $conn->insert_id;
        $stmt->close();
    }

    // 2. Insere endereço
    $cepFormatado = substr($cep, 0, 5) . '-' . substr($cep, 5);
    $comp = $complemento ?: null;

    $stmt = $conn->prepare('INSERT INTO enderecos (cliente_id, cep, rua, numero, complemento, bairro, cidade) VALUES (?,?,?,?,?,?,?)');
    $stmt->bind_param('issssss', $clienteId, $cepFormatado, $rua, $numero, $comp, $bairro, $cidade);
    $stmt->execute();
    $enderecoId = $conn->insert_id;
    $stmt->close();

    // 3. Insere solicitação
    $protocolo  = gerarProtocolo();
    $periodoVal = $periodo ?: null;
    $obsVal     = $obs ?: null;

    $stmt = $conn->prepare('INSERT INTO solicitacoes (protocolo, cliente_id, endereco_id, quantidade, data_coleta, periodo, observacoes) VALUES (?,?,?,?,?,?,?)');
    $stmt->bind_param('siissss', $protocolo, $clienteId, $enderecoId, $quantidade, $dataColeta, $periodoVal, $obsVal);
    $stmt->execute();
    $stmt->close();

    $conn->commit();

    echo json_encode([
        'success'   => true,
        'protocolo' => $protocolo,
        'message'   => 'Solicitação registrada com sucesso!'
    ]);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Erro interno. Tente novamente mais tarde.'
    ]);
} finally {
    $conn->close();
}
