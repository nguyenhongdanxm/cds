<?php
require_once __DIR__ . '/database.php';

function nt_food_suppliers(): array {
    return cds_db()->query('SELECT id, name, address, phone, tax_code, active
        FROM cds_noitru_food_supplier ORDER BY active DESC,name,id')->fetchAll(PDO::FETCH_ASSOC);
}

function nt_food_supplier_id($value): ?int {
    if ($value === '' || $value === null) return null;
    $id = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
    if ($id === false) throw new InvalidArgumentException('Nhà cung cấp không hợp lệ.');
    return $id;
}

function nt_food_supplier_values(array $input): array {
    $values = [];
    foreach (['name'=>191,'address'=>255,'phone'=>50,'tax_code'=>32] as $key=>$limit) {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('Thông tin nhà cung cấp không hợp lệ.');
        }
        $value = trim(preg_replace('/\s+/u', ' ', $value));
        if (mb_strlen($value, 'UTF-8') > $limit) throw new InvalidArgumentException('Thông tin nhà cung cấp quá dài.');
        $values[] = $value;
    }
    if ($values[0] === '') throw new InvalidArgumentException('Cần nhập tên nhà cung cấp.');
    $values[] = ($input['active'] ?? '') === '1' ? 1 : 0;
    return $values;
}

function nt_food_supplier_save(array $input): void {
    $id = nt_food_supplier_id($input['supplier_id'] ?? null);
    $values = nt_food_supplier_values($input);
    $db = cds_db();
    try {
        if ($id === null) {
            $db->prepare('INSERT INTO cds_noitru_food_supplier (name,address,phone,tax_code,active) VALUES (?,?,?,?,?)')->execute($values);
        } else {
            $update = $db->prepare('UPDATE cds_noitru_food_supplier SET name=?,address=?,phone=?,tax_code=?,active=? WHERE id=?');
            $update->execute([...$values,$id]);
            if (!$update->rowCount()) {
                $exists = $db->prepare('SELECT id FROM cds_noitru_food_supplier WHERE id=?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) throw new InvalidArgumentException('Nhà cung cấp không còn tồn tại.');
            }
        }
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') throw new InvalidArgumentException('Tên và địa chỉ nhà cung cấp đã có trong danh mục.');
        throw $error;
    }
}

function nt_food_supplier_import(array $rows): int {
    if (!$rows || count($rows) > 100) throw new InvalidArgumentException('Cần từ 1 đến 100 nhà cung cấp.');
    $db = cds_db();
    $db->beginTransaction();
    try {
        foreach (array_values($rows) as $index=>$row) {
            if (!is_array($row)) throw new InvalidArgumentException('Dữ liệu nhập không hợp lệ.');
            try {
                nt_food_supplier_save(['supplier_id'=>null, 'active'=>'1'] + $row);
            } catch (InvalidArgumentException $error) {
                throw new InvalidArgumentException('Dòng '.($index + 1).' trong bảng xem trước. '.$error->getMessage());
            }
        }
        $db->commit();
        return count($rows);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function nt_food_supplier_for_purchase(PDO $db, int $id): array {
    $query = $db->prepare('SELECT name,address FROM cds_noitru_food_supplier WHERE id=? AND active=1 FOR UPDATE');
    $query->execute([$id]);
    $supplier = $query->fetch(PDO::FETCH_ASSOC);
    if (!$supplier) throw new InvalidArgumentException('Nhà cung cấp đã ngừng sử dụng hoặc không tồn tại.');
    return $supplier;
}
