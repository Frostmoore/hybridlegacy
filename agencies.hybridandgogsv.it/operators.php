<?php
require_once 'head.php'; // Includo head.php (che include db.php, jQuery e Bootstrap)
require_once 'nav.php'; // Includo la navbar

// Avvio la sessione solo se non è già attiva
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Controllo se l'utente è autenticato
if (!isset($_SESSION['user_id']) && $_SESSION['active'] != 1) {
    header("Location: login.php");
    exit();
}

if($_SESSION['username'] != 'Sara Appolloni' && $_SESSION['username'] != 'smp-webmaster'){
    header("Location: home.php");
    exit();
}

try {
    $pdo = new PDO($dsn, $username, $password);
    // settiamo l'errore su eccezioni (facoltativo ma consigliato)
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Creiamo la query con LEFT JOIN
    $sql = "
        SELECT 
            o.id,
            o.username,
            o.email,
            o.first_login,
            o.last_login,
            o.active,
            o.agid,
            a.nome_agenzia AS nome_agenzia
        FROM operatori AS o
        LEFT JOIN agenzie_new AS a ON o.agid = a.id
        ORDER BY o.id ASC
    ";

    // Prepariamo la query
    $stmt = $pdo->prepare($sql);

    // Eseguiamo la query
    $stmt->execute();

    // Recuperiamo i risultati in un array associativo
    $operatori = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    echo "Connessione fallita: " . $e->getMessage();
}

$agenzieStmt = $pdo->query("SELECT id, nome_agenzia FROM agenzie_new ORDER BY nome_agenzia ASC");
$agenzie = $agenzieStmt->fetchAll(PDO::FETCH_ASSOC);


?>

<div class="container mt-5">
    <h1 class="mb-4">Gestione Operatori</h1>
    
    <table class="table table-striped table-bordered shadow-lg">
        <thead class="table-dark">
            <tr>
                <th>ID</th>
                <th>Username</th>
                <th>Email</th>
                <th>Primo Accesso</th>
                <th>Ultimo Accesso</th>
                <th>Attivo</th>
                <th>Agenzia</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($operatori): ?>
                <?php foreach ($operatori as $operatore): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($operatore['id']); ?></td>
                        <td><?php echo htmlspecialchars($operatore['username']); ?></td>
                        <td><?php echo htmlspecialchars($operatore['email']); ?></td>
                        <td><?php echo htmlspecialchars($operatore['first_login']); ?></td>
                        <td><?php echo htmlspecialchars($operatore['last_login']); ?></td>
                        <td style="text-align:center; vertical-align:middle;">
                            <input 
                                type="checkbox"
                                class="toggle-active"
                                data-operator-id="<?php echo htmlspecialchars($operatore['id']); ?>"
                                <?php echo $operatore['active'] == 1 ? 'checked' : ''; ?>
                            />
                        </td>
                        <td>
                            <select class="form-select select-agenzia" data-operator-id="<?php echo $operatore['id']; ?>">
                                <option value="">Seleziona agenzia</option>
                                <?php foreach ($agenzie as $agenzia): ?>
                                    <option value="<?php echo $agenzia['id']; ?>" <?php echo ($agenzia['id'] == $operatore['agid']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($agenzia['nome_agenzia']); ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </td>

                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="text-center">Nessun operatore trovato</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

</div>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Gestione checkbox (attiva/disattiva operatore)
        document.querySelectorAll('.toggle-active').forEach(function(checkbox) {
            checkbox.addEventListener('change', function() {
            const operatorId = this.getAttribute('data-operator-id');
            // Se il checkbox è spuntato, active = 1, altrimenti 0
            const isActive = this.checked ? 1 : 0;

            fetch('api/v1/activate_operator.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                id: operatorId,
                active: isActive
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                console.log('Operatore aggiornato con successo');
                } else {
                console.error('Errore durante l\'aggiornamento:', data.message);
                }
            })
            .catch(error => console.error('Errore fetch:', error));
            });
        });
        
        document.querySelectorAll('.select-agenzia').forEach(function(select) {
            select.addEventListener('change', function() {
                const operatorId = this.getAttribute('data-operator-id');
                const agenziaId = this.value;
        
                fetch('api/v1/update_agenzia.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: operatorId, agid: agenziaId })
                })
                .then(response => {
                    console.log('Raw response:', response);
                    return response.json(); // qui può schiantare se il JSON è vuoto
                })
                .then(data => {
                    console.log('Parsed JSON:', data);
                    if (!data.success) console.error('Errore:', data.message);
                })
                .catch(error => console.error('Errore fetch:', error));


            });
        });

    });
</script>

<?php
require_once 'footer.php'; // Includo il footer
?>