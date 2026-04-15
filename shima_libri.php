<?php
//Islam Shima 5CI

//Database
$dsn = 'mysql:host=localhost;dbname=biblioteca;charset=utf8mb4';
$utente = 'root';
$password = '';

try {
    $pdo = new PDO($dsn, $utente, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    risposta(500, ['errore' => 'Connessione al database fallita.']);
}

//Tabella
$pdo->exec("CREATE TABLE IF NOT EXISTS libri (
    id     INT UNSIGNED    PRIMARY KEY AUTO_INCREMENT,
    titolo VARCHAR(255)    NOT NULL,
    autore VARCHAR(255)    NOT NULL,
    anno   SMALLINT UNSIGNED NOT NULL
)");

//Valori di partenza
$count = $pdo->query("SELECT COUNT(*) FROM libri")->fetchColumn();
if ($count == 0) {
    $pdo->exec("INSERT INTO libri (titolo, autore, anno) VALUES
        ('Test1', 'Tutu1', 1111),
        ('Test2', 'Tutu2', 1222),
        ('Test3', 'Tutu3', 1333)
    ");
}

header('Content-Type: application/json; charset=utf-8');

function risposta(int $httpCode, mixed $data): void {
    http_response_code($httpCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function leggiBodyJson(): array {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    if (!is_array($data)) {
        risposta(400, ['errore' => 'Body JSON non valido o assente.']);
    }
    return $data;
}

function sanificaStringa(string $valore): string {
    return htmlspecialchars(strip_tags(trim($valore)), ENT_QUOTES, 'UTF-8');
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$id     = isset($_GET['id']) ? filter_var($_GET['id'], FILTER_VALIDATE_INT) : null;

if (isset($_GET['id']) && $id === false) {
    risposta(400, ['errore' => '"id" deve essere un intero.']);
}

switch ($metodo) {
    //Elenca i libri
    case 'GET':
        $libri = $pdo->query("SELECT * FROM libri ORDER BY id")->fetchAll();
        // Converti le stringhe numeriche in interi
        $libri = array_map(function($libro) {
            $libro['id']   = (int) $libro['id'];
            $libro['anno'] = (int) $libro['anno'];
            return $libro;
        }, $libri);
        risposta(200, $libri);

    //Aggiungi un libro
    case 'POST':
    $body = leggiBodyJson();

    //Validazione - 'id' rimosso
    foreach (['titolo', 'autore', 'anno'] as $campo) {
        if (!array_key_exists($campo, $body)) {
            risposta(400, ['errore' => "Campo obbligatorio mancante: \"$campo\"."]);
        }
    }

    $titolo = sanificaStringa((string) $body['titolo']);
    $autore = sanificaStringa((string) $body['autore']);
    $anno   = filter_var($body['anno'], FILTER_VALIDATE_INT);

    if ($titolo === '') {
        risposta(400, ['errore' => '"titolo" non può essere vuoto.']);
    }
    if ($autore === '') {
        risposta(400, ['errore' => '"autore" non può essere vuoto.']);
    }
    if ($anno === false || $anno < 1 || $anno > (int) date('Y')) {
        risposta(400, ['errore' => '"anno" deve essere un anno valido.']);
    }

    // Niente più verifica duplicato id, niente più id nel INSERT
    $stmt = $pdo->prepare("INSERT INTO libri (titolo, autore, anno) VALUES (?, ?, ?)");
    $stmt->execute([$titolo, $autore, $anno]);

    $nuovoId = (int) $pdo->lastInsertId();

    risposta(201, ['id' => $nuovoId, 'titolo' => $titolo, 'autore' => $autore, 'anno' => $anno]);

    //Rimuovi un libro
    case 'DELETE':
        if ($id === null) {
            risposta(400, ['errore' => 'Parametro "id" obbligatorio per DELETE.']);
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM libri WHERE id = ?");
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() == 0) {
            risposta(404, ['errore' => "Nessun libro trovato con id $id."]);
        }

        $stmt = $pdo->prepare("DELETE FROM libri WHERE id = ?");
        $stmt->execute([$id]);

        risposta(200, ['messaggio' => "Libro con id $id eliminato con successo."]);

    //Aggiorna un libro
    case 'PUT':
        if ($id === null) {
            risposta(400, ['errore' => 'Parametro "id" obbligatorio per PUT.']);
        }

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM libri WHERE id = ?");
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() == 0) {
            risposta(404, ['errore' => "Nessun libro trovato con id $id."]);
        }

        $body   = leggiBodyJson();
        $campi  = [];
        $valori = [];

        if (isset($body['titolo'])) {
            $titolo = sanificaStringa((string) $body['titolo']);
            if ($titolo === '') {
                risposta(400, ['errore' => '"titolo" non può essere vuoto.']);
            }
            $campi[]  = 'titolo = ?';
            $valori[] = $titolo;
        }

        if (isset($body['autore'])) {
            $autore = sanificaStringa((string) $body['autore']);
            if ($autore === '') {
                risposta(400, ['errore' => '"autore" non può essere vuoto.']);
            }
            $campi[]  = 'autore = ?';
            $valori[] = $autore;
        }

        if (isset($body['anno'])) {
            $anno = filter_var($body['anno'], FILTER_VALIDATE_INT);
            if ($anno === false || $anno < 1 || $anno > (int) date('Y')) {
                risposta(400, ['errore' => '"anno" deve essere un anno valido.']);
            }
            $campi[]  = 'anno = ?';
            $valori[] = $anno;
        }

        if (empty($campi)) {
            risposta(400, ['errore' => 'Nessun campo valido fornito per aggiornamento.']);
        }

        $valori[] = $id;
        $stmt = $pdo->prepare("UPDATE libri SET " . implode(', ', $campi) . " WHERE id = ?");
        $stmt->execute($valori);

        risposta(200, ['messaggio' => "Libro con id $id aggiornato con successo."]);

    default:
        risposta(405, ['errore' => "Metodo HTTP \"$metodo\" non supportato."]);
}