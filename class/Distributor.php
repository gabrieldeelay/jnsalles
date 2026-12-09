<?php

require_once dirname(__DIR__) . '/settings.php';

class Distributor extends DBConnection
{
    private const EXPIRATION_MINUTES = 5;
    private const MAX_ACTIVE_PIX = 30;

    public function __construct()
    {
        parent::__construct();
    }

    public static function ensureSchema($connection)
    {
        static $ready = false;
        if ($ready) {
            return true;
        }

        $sql = 'CREATE TABLE IF NOT EXISTS `distributor_pix` ('
            . '`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
            . '`order_id` INT UNSIGNED NOT NULL,'
            . '`product_id` INT UNSIGNED NOT NULL,'
            . '`customer_id` INT UNSIGNED NOT NULL,'
            . '`created_by` INT UNSIGNED NOT NULL,'
            . '`amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,'
            . '`expires_at` DATETIME NOT NULL,'
            . '`status` TINYINT UNSIGNED NOT NULL DEFAULT 1,'
            . '`date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,'
            . 'PRIMARY KEY (`id`),'
            . 'UNIQUE KEY `uq_distributor_pix_order` (`order_id`),'
            . 'KEY `idx_distributor_pix_expiration` (`status`, `expires_at`),'
            . 'KEY `idx_distributor_pix_created_by` (`created_by`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        if (!$connection->query($sql)) {
            error_log('[distributor] schema creation failed: ' . $connection->error);
            return false;
        }

        $ready = true;
        return true;
    }

    private function authorized()
    {
        return !empty($_SESSION['userdata']['firstname']) && (int) ($_SESSION['userdata']['type'] ?? 0) === 1;
    }

    private function response($data)
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function expireStalePix()
    {
        if (!self::ensureSchema($this->conn)) {
            return false;
        }

        $this->conn->begin_transaction();
        try {
            $pending = $this->conn->query(
                'SELECT d.id, o.id AS order_id, o.product_id, o.quantity '
                . 'FROM distributor_pix d INNER JOIN order_list o ON o.id = d.order_id '
                . 'WHERE d.status = 1 AND o.status = 1 AND d.expires_at <= NOW() FOR UPDATE'
            );
            while ($pending && ($row = $pending->fetch_assoc())) {
                $orderId = (int) $row['order_id'];
                $productId = (int) $row['product_id'];
                $quantity = (int) $row['quantity'];
                $cancel = $this->conn->prepare('UPDATE order_list SET status = 3, date_updated = NOW() WHERE id = ? AND status = 1');
                $cancel->bind_param('i', $orderId);
                $cancel->execute();
                $changed = $cancel->affected_rows;
                $cancel->close();
                if ($changed > 0 && $quantity > 0) {
                    $stock = $this->conn->prepare('UPDATE product_list SET pending_numbers = GREATEST(0, pending_numbers - ?) WHERE id = ?');
                    $stock->bind_param('ii', $quantity, $productId);
                    $stock->execute();
                    $stock->close();
                }
                $mark = $this->conn->prepare('UPDATE distributor_pix SET status = 3 WHERE id = ?');
                $distributorId = (int) $row['id'];
                $mark->bind_param('i', $distributorId);
                $mark->execute();
                $mark->close();
            }

            $this->conn->query(
                'UPDATE distributor_pix d INNER JOIN order_list o ON o.id = d.order_id '
                . 'SET d.status = 2 WHERE d.status = 1 AND o.status = 2'
            );
            $this->conn->commit();
            return true;
        } catch (Throwable $error) {
            $this->conn->rollback();
            error_log('[distributor] stale pix cleanup failed: ' . $error->getMessage());
            return false;
        }
    }

    private function normalizeNumber($number, $totalNumbers)
    {
        if (!ctype_digit((string) $number)) {
            return null;
        }
        $number = (int) $number;
        if ($number < 0 || $number >= $totalNumbers) {
            return null;
        }
        $width = max(1, strlen((string) ($totalNumbers - 1)));
        return str_pad((string) $number, $width, '0', STR_PAD_LEFT);
    }

    private function usedNumbers($productId, $totalNumbers)
    {
        $used = [];
        $statement = $this->conn->prepare('SELECT order_numbers FROM order_list WHERE product_id = ? AND status <> 3 AND order_numbers IS NOT NULL');
        $statement->bind_param('i', $productId);
        $statement->execute();
        $result = $statement->get_result();
        while ($row = $result->fetch_assoc()) {
            foreach (preg_split('/\s*,\s*/', (string) $row['order_numbers']) as $number) {
                if (ctype_digit($number)) {
                    $normalized = $this->normalizeNumber($number, $totalNumbers);
                    if ($normalized !== null) {
                        $used[$normalized] = true;
                    }
                }
            }
        }
        $statement->close();
        return $used;
    }

    private function randomNumbers($productId, $totalNumbers, $quantity)
    {
        $used = $this->usedNumbers($productId, $totalNumbers);
        if ($totalNumbers - count($used) < $quantity) {
            return [];
        }

        $selected = [];
        $attempts = max(1000, $quantity * 50);
        for ($attempt = 0; count($selected) < $quantity && $attempt < $attempts; $attempt++) {
            $candidate = $this->normalizeNumber((string) random_int(0, $totalNumbers - 1), $totalNumbers);
            if (!isset($used[$candidate]) && !isset($selected[$candidate])) {
                $selected[$candidate] = true;
            }
        }
        if (count($selected) < $quantity) {
            for ($candidate = 0; $candidate < $totalNumbers && count($selected) < $quantity; $candidate++) {
                $normalized = $this->normalizeNumber((string) $candidate, $totalNumbers);
                if (!isset($used[$normalized]) && !isset($selected[$normalized])) {
                    $selected[$normalized] = true;
                }
            }
        }
        $numbers = array_keys($selected);
        shuffle($numbers);
        return $numbers;
    }

    private function specificNumbers($raw, $totalNumbers)
    {
        $tokens = preg_split('/[\s,;]+/', trim((string) $raw), -1, PREG_SPLIT_NO_EMPTY);
        if (!$tokens) {
            return [];
        }
        $numbers = [];
        foreach ($tokens as $token) {
            $normalized = $this->normalizeNumber($token, $totalNumbers);
            if ($normalized === null) {
                return [];
            }
            $numbers[$normalized] = true;
        }
        return array_keys($numbers);
    }

    private function numbersAreFree($productId, array $numbers, $totalNumbers)
    {
        $used = $this->usedNumbers($productId, $totalNumbers);
        foreach ($numbers as $number) {
            if (isset($used[$number])) {
                return false;
            }
        }
        return true;
    }

    private function activePixCount()
    {
        $query = $this->conn->query(
            'SELECT COUNT(*) AS total FROM distributor_pix d INNER JOIN order_list o ON o.id = d.order_id '
            . 'WHERE d.status = 1 AND o.status = 1 AND d.expires_at > NOW()'
        );
        $row = $query ? $query->fetch_assoc() : null;
        return (int) ($row['total'] ?? 0);
    }

    private function cancelGeneratedOrder($orderId, $distributorId, $productId, $quantity)
    {
        $this->conn->begin_transaction();
        try {
            $cancel = $this->conn->prepare('UPDATE order_list SET status = 3, date_updated = NOW() WHERE id = ? AND status = 1');
            $cancel->bind_param('i', $orderId);
            $cancel->execute();
            $changed = $cancel->affected_rows;
            $cancel->close();
            if ($changed > 0) {
                $stock = $this->conn->prepare('UPDATE product_list SET pending_numbers = GREATEST(0, pending_numbers - ?) WHERE id = ?');
                $stock->bind_param('ii', $quantity, $productId);
                $stock->execute();
                $stock->close();
            }
            $mark = $this->conn->prepare('UPDATE distributor_pix SET status = 3 WHERE id = ?');
            $mark->bind_param('i', $distributorId);
            $mark->execute();
            $mark->close();
            $this->conn->commit();
        } catch (Throwable $error) {
            $this->conn->rollback();
            error_log('[distributor] generated pix rollback failed: ' . $error->getMessage());
        }
    }

    public function listPix()
    {
        if (!$this->authorized() || !self::ensureSchema($this->conn)) {
            return $this->response(['status' => 'failed', 'msg' => 'Não autorizado.']);
        }
        $this->expireStalePix();
        $result = $this->conn->query(
            'SELECT d.id, d.amount, d.expires_at, o.id AS order_id, o.status AS order_status, '
            . 'o.pix_code, o.pix_qrcode, o.order_numbers, p.name AS campaign_name, '
            . 'c.firstname, c.lastname FROM distributor_pix d '
            . 'INNER JOIN order_list o ON o.id = d.order_id '
            . 'INNER JOIN product_list p ON p.id = d.product_id '
            . 'INNER JOIN customer_list c ON c.id = d.customer_id '
            . 'WHERE d.expires_at > NOW() AND d.status <> 3 AND o.status <> 3 '
            . 'ORDER BY d.id DESC LIMIT 30'
        );
        $pix = [];
        while ($result && ($row = $result->fetch_assoc())) {
            $expiresAt = strtotime((string) $row['expires_at']);
            $pix[] = [
                'id' => (int) $row['id'],
                'order_id' => (int) $row['order_id'],
                'amount' => number_format((float) $row['amount'], 2, ',', '.'),
                'expires_at' => (string) $row['expires_at'],
                'remaining_seconds' => max(0, $expiresAt - time()),
                'status' => (int) $row['order_status'] === 2 ? 'paid' : 'pending',
                'pix_code' => (string) $row['pix_code'],
                'pix_qrcode' => (string) $row['pix_qrcode'],
                'numbers' => (string) $row['order_numbers'],
                'campaign' => (string) $row['campaign_name'],
                'customer' => trim((string) $row['firstname'] . ' ' . (string) $row['lastname']),
            ];
        }
        return $this->response(['status' => 'success', 'active_limit' => self::MAX_ACTIVE_PIX, 'pix' => $pix]);
    }

    public function generatePix()
    {
        if (!$this->authorized() || !self::ensureSchema($this->conn)) {
            return $this->response(['status' => 'failed', 'msg' => 'Não autorizado.']);
        }
        $this->expireStalePix();
        if ($this->activePixCount() >= self::MAX_ACTIVE_PIX) {
            return $this->response(['status' => 'failed', 'msg' => 'O limite de 30 PIX simultâneos já foi atingido.']);
        }

        $productId = (int) ($_POST['product_id'] ?? 0);
        $customerId = (int) ($_POST['customer_id'] ?? 0);
        $mode = ($_POST['allocation_mode'] ?? 'random') === 'specific' ? 'specific' : 'random';
        $quantity = max(0, (int) ($_POST['quantity'] ?? 0));
        if ($productId <= 0 || $customerId <= 0) {
            return $this->response(['status' => 'failed', 'msg' => 'Escolha a campanha e o cliente.']);
        }

        $this->conn->begin_transaction();
        try {
            $productStatement = $this->conn->prepare(
                'SELECT name, price, qty_numbers, paid_numbers, pending_numbers FROM product_list '
                . 'WHERE id = ? AND delete_flag = 0 AND status <> 3 LIMIT 1 FOR UPDATE'
            );
            $productStatement->bind_param('i', $productId);
            $productStatement->execute();
            $product = $productStatement->get_result()->fetch_assoc();
            $productStatement->close();
            if (!$product) {
                throw new RuntimeException('Campanha não encontrada ou indisponível.');
            }

            $customerStatement = $this->conn->prepare('SELECT id, firstname, lastname, email, cpf, phone FROM customer_list WHERE id = ? LIMIT 1');
            $customerStatement->bind_param('i', $customerId);
            $customerStatement->execute();
            $customer = $customerStatement->get_result()->fetch_assoc();
            $customerStatement->close();
            if (!$customer) {
                throw new RuntimeException('Cliente não localizado.');
            }

            $totalNumbers = (int) $product['qty_numbers'];
            $numbers = $mode === 'specific'
                ? $this->specificNumbers($_POST['numbers'] ?? '', $totalNumbers)
                : $this->randomNumbers($productId, $totalNumbers, $quantity);
            if ($mode === 'specific') {
                $quantity = count($numbers);
            }
            if ($quantity < 1 || $quantity > 50000 || count($numbers) !== $quantity) {
                throw new RuntimeException($mode === 'specific' ? 'Informe cotas específicas válidas e livres.' : 'Informe uma quantidade válida de cotas livres.');
            }
            if (!$this->numbersAreFree($productId, $numbers, $totalNumbers)) {
                throw new RuntimeException('Uma das cotas escolhidas já foi utilizada. Atualize e tente novamente.');
            }
            $available = $totalNumbers - (int) $product['paid_numbers'] - (int) $product['pending_numbers'];
            if ($quantity > $available) {
                throw new RuntimeException('A campanha não possui cotas livres suficientes.');
            }

            $amount = round((float) $product['price'] * $quantity, 2);
            if ($amount <= 0) {
                throw new RuntimeException('A campanha precisa ter um valor de cota maior que zero.');
            }
            $code = 'D-' . uniqidReal();
            $orderToken = hash('sha256', $code . microtime(true));
            $productName = (string) $product['name'];
            $orderNumbers = implode(',', $numbers);
            $paymentMethod = 'Distribuidor';
            $expiration = (string) self::EXPIRATION_MINUTES;
            $createdAt = date('Y-m-d H:i:s');
            $pendingStatus = 1;
            $orderStatement = $this->conn->prepare(
                'INSERT INTO order_list (code, customer_id, product_name, quantity, status, total_amount, order_token, '
                . 'order_numbers, product_id, payment_method, order_expiration, date_created, date_updated) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $orderStatement->bind_param('sisiidssissss', $code, $customerId, $productName, $quantity, $pendingStatus, $amount, $orderToken, $orderNumbers, $productId, $paymentMethod, $expiration, $createdAt, $createdAt);
            if (!$orderStatement->execute()) {
                throw new RuntimeException('Não foi possível criar o pedido do PIX.');
            }
            $orderId = (int) $this->conn->insert_id;
            $orderStatement->close();

            $itemStatement = $this->conn->prepare('INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
            $unitPrice = (float) $product['price'];
            $itemStatement->bind_param('iiid', $orderId, $productId, $quantity, $unitPrice);
            if (!$itemStatement->execute()) {
                throw new RuntimeException('Não foi possível registrar as cotas do PIX.');
            }
            $itemStatement->close();

            $stockStatement = $this->conn->prepare('UPDATE product_list SET pending_numbers = pending_numbers + ? WHERE id = ?');
            $stockStatement->bind_param('ii', $quantity, $productId);
            if (!$stockStatement->execute()) {
                throw new RuntimeException('Não foi possível reservar as cotas do PIX.');
            }
            $stockStatement->close();

            $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->modify('+' . self::EXPIRATION_MINUTES . ' minutes')->format('Y-m-d H:i:s');
            $createdBy = (int) $_SESSION['userdata']['id'];
            $pixStatus = 1;
            $pixStatement = $this->conn->prepare('INSERT INTO distributor_pix (order_id, product_id, customer_id, created_by, amount, expires_at, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $pixStatement->bind_param('iiiidsi', $orderId, $productId, $customerId, $createdBy, $amount, $expiresAt, $pixStatus);
            if (!$pixStatement->execute()) {
                throw new RuntimeException('Não foi possível registrar a janela do PIX.');
            }
            $distributorId = (int) $this->conn->insert_id;
            $pixStatement->close();
            $this->conn->commit();
        } catch (Throwable $error) {
            $this->conn->rollback();
            error_log('[distributor] pix order failed: ' . $error->getMessage());
            return $this->response(['status' => 'failed', 'msg' => $error->getMessage()]);
        }

        $payment = payment_create_pix(
            $orderId,
            $amount,
            trim((string) $customer['firstname'] . ' ' . (string) $customer['lastname']),
            (string) $customer['email'],
            (string) $customer['cpf'],
            self::EXPIRATION_MINUTES,
            (string) $customer['phone']
        );
        if (!empty($payment['queued'])) {
            $this->cancelGeneratedOrder($orderId, $distributorId, $productId, $quantity);
            return $this->response(['status' => 'failed', 'msg' => 'O gateway está ocupado. Tente gerar este PIX novamente em alguns segundos.']);
        }
        if (empty($payment['ok'])) {
            $this->cancelGeneratedOrder($orderId, $distributorId, $productId, $quantity);
            return $this->response(['status' => 'failed', 'msg' => $payment['message'] ?? 'Não foi possível gerar o PIX.']);
        }

        $orderStatement = $this->conn->prepare('SELECT pix_code, pix_qrcode FROM order_list WHERE id = ? LIMIT 1');
        $orderStatement->bind_param('i', $orderId);
        $orderStatement->execute();
        $order = $orderStatement->get_result()->fetch_assoc();
        $orderStatement->close();
        if (!$order || trim((string) $order['pix_code']) === '') {
            $this->cancelGeneratedOrder($orderId, $distributorId, $productId, $quantity);
            return $this->response(['status' => 'failed', 'msg' => 'O gateway não devolveu o código PIX.']);
        }

        return $this->response([
            'status' => 'success',
            'msg' => 'PIX gerado com sucesso.',
            'pix' => [
                'id' => $distributorId,
                'order_id' => $orderId,
                'amount' => number_format($amount, 2, ',', '.'),
                'expires_at' => $expiresAt,
                'remaining_seconds' => self::EXPIRATION_MINUTES * 60,
                'status' => 'pending',
                'pix_code' => (string) $order['pix_code'],
                'pix_qrcode' => (string) $order['pix_qrcode'],
                'numbers' => $orderNumbers,
                'campaign' => (string) $product['name'],
                'customer' => trim((string) $customer['firstname'] . ' ' . (string) $customer['lastname']),
            ],
        ]);
    }

    public function assignQuotas()
    {
        if (!$this->authorized()) {
            return $this->response(['status' => 'failed', 'msg' => 'Não autorizado.']);
        }
        $productId = (int) ($_POST['product_id'] ?? 0);
        $customerId = (int) ($_POST['customer_id'] ?? 0);
        $mode = ($_POST['allocation_mode'] ?? 'random') === 'specific' ? 'specific' : 'random';
        $quantity = max(0, (int) ($_POST['quantity'] ?? 0));
        if ($productId <= 0 || $customerId <= 0) {
            return $this->response(['status' => 'failed', 'msg' => 'Escolha a campanha e o cliente.']);
        }

        $this->conn->begin_transaction();
        try {
            $productStatement = $this->conn->prepare('SELECT name, price, qty_numbers, paid_numbers, pending_numbers FROM product_list WHERE id = ? AND delete_flag = 0 AND status <> 3 LIMIT 1 FOR UPDATE');
            $productStatement->bind_param('i', $productId);
            $productStatement->execute();
            $product = $productStatement->get_result()->fetch_assoc();
            $productStatement->close();
            if (!$product) {
                throw new RuntimeException('Campanha não encontrada ou indisponível.');
            }
            $customerStatement = $this->conn->prepare('SELECT id FROM customer_list WHERE id = ? LIMIT 1');
            $customerStatement->bind_param('i', $customerId);
            $customerStatement->execute();
            $customerExists = $customerStatement->get_result()->num_rows === 1;
            $customerStatement->close();
            if (!$customerExists) {
                throw new RuntimeException('Cliente não localizado.');
            }

            $totalNumbers = (int) $product['qty_numbers'];
            $numbers = $mode === 'specific'
                ? $this->specificNumbers($_POST['numbers'] ?? '', $totalNumbers)
                : $this->randomNumbers($productId, $totalNumbers, $quantity);
            if ($mode === 'specific') {
                $quantity = count($numbers);
            }
            if ($quantity < 1 || $quantity > 50000 || count($numbers) !== $quantity) {
                throw new RuntimeException($mode === 'specific' ? 'Informe cotas específicas válidas e livres.' : 'Informe uma quantidade válida de cotas livres.');
            }
            if (!$this->numbersAreFree($productId, $numbers, $totalNumbers)) {
                throw new RuntimeException('Uma das cotas escolhidas já foi utilizada. Atualize e tente novamente.');
            }
            $available = $totalNumbers - (int) $product['paid_numbers'] - (int) $product['pending_numbers'];
            if ($quantity > $available) {
                throw new RuntimeException('A campanha não possui cotas livres suficientes.');
            }

            $code = 'D-COTA-' . uniqidReal();
            $orderToken = hash('sha256', $code . microtime(true));
            $productName = (string) $product['name'];
            $orderNumbers = implode(',', $numbers);
            $paymentMethod = 'Distribuidor';
            $zeroAmount = 0.0;
            $discountAmount = round((float) $product['price'] * $quantity, 2);
            $paidStatus = 2;
            $createdAt = date('Y-m-d H:i:s');
            $zeroExpiration = '0';
            $orderStatement = $this->conn->prepare(
                'INSERT INTO order_list (code, customer_id, product_name, quantity, status, total_amount, order_token, '
                . 'order_numbers, product_id, payment_method, order_expiration, discount_amount, date_created, date_updated) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $orderStatement->bind_param('sisiidssissdss', $code, $customerId, $productName, $quantity, $paidStatus, $zeroAmount, $orderToken, $orderNumbers, $productId, $paymentMethod, $zeroExpiration, $discountAmount, $createdAt, $createdAt);
            if (!$orderStatement->execute()) {
                throw new RuntimeException('Não foi possível registrar a distribuição.');
            }
            $orderId = (int) $this->conn->insert_id;
            $orderStatement->close();

            $itemStatement = $this->conn->prepare('INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
            $itemStatement->bind_param('iiid', $orderId, $productId, $quantity, $zeroAmount);
            if (!$itemStatement->execute()) {
                throw new RuntimeException('Não foi possível registrar as cotas distribuídas.');
            }
            $itemStatement->close();

            $stockStatement = $this->conn->prepare('UPDATE product_list SET paid_numbers = paid_numbers + ? WHERE id = ?');
            $stockStatement->bind_param('ii', $quantity, $productId);
            if (!$stockStatement->execute()) {
                throw new RuntimeException('Não foi possível atualizar o estoque da campanha.');
            }
            $stockStatement->close();
            $userName = $this->conn->real_escape_string((string) ($_SESSION['userdata']['firstname'] ?? 'admin'));
            $this->conn->query("INSERT INTO logs (origin, description) VALUES ('ORDER', 'Distribuição de {$quantity} cotas no pedido {$orderId} pelo usuário {$userName}')");
            $this->conn->commit();
        } catch (Throwable $error) {
            $this->conn->rollback();
            error_log('[distributor] quota assignment failed: ' . $error->getMessage());
            return $this->response(['status' => 'failed', 'msg' => $error->getMessage()]);
        }

        return $this->response([
            'status' => 'success',
            'msg' => 'Cotas distribuídas com sucesso.',
            'order_id' => $orderId,
            'numbers' => $numbers,
        ]);
    }
}

if (basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === basename(__FILE__)) {
    $distributor = new Distributor();
    $action = strtolower((string) ($_GET['action'] ?? ''));
    header('Content-Type: application/json; charset=UTF-8');
    switch ($action) {
        case 'list_pix':
            echo $distributor->listPix();
            break;
        case 'generate_pix':
            echo $distributor->generatePix();
            break;
        case 'assign_quotas':
            echo $distributor->assignQuotas();
            break;
        default:
            echo json_encode(['status' => 'failed', 'msg' => 'Ação inválida.'], JSON_UNESCAPED_UNICODE);
            break;
    }
}
