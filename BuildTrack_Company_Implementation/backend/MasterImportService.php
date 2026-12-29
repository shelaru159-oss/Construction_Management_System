<?php
namespace App\Modules\MasterData\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class MasterImportService
{
    public function validateCsv(int $companyId, string $table, string $csvPath): array
    {
        $allowed = [
            'project_types' => ['code','name'], 'site_locations' => ['code','name'],
            'cost_codes' => ['code','name','parent_code'], 'work_activities' => ['code','name','unit_code'],
            'units_of_measure' => ['code','name'], 'material_categories' => ['code','name'],
            'vendors' => ['code','name','tax_no'], 'contractors' => ['code','name','tax_no'],
            'clients' => ['code','name','tax_no'], 'labour_trades' => ['code','name'],
            'equipment_categories' => ['code','name'], 'expense_heads' => ['code','name'],
            'tax_codes' => ['code','name','rate'],
        ];
        if (!isset($allowed[$table])) throw new DomainException('Unsupported master data type');

        $handle = fopen($csvPath, 'r');
        if (!$handle) throw new DomainException('Unable to read import file');
        $headers = fgetcsv($handle);
        $errors = []; $preview = []; $line = 1;
        while (($row = fgetcsv($handle)) !== false) {
            $line++; $data = array_combine($headers ?: [], $row);
            if (!$data) { $errors[] = ['line' => $line, 'error' => 'Invalid column count']; continue; }
            $lineErrors = [];
            foreach ($allowed[$table] as $field) {
                if (!array_key_exists($field, $data)) $lineErrors[] = "Missing column: {$field}";
            }
            $code = trim((string)($data['code'] ?? '')); $name = trim((string)($data['name'] ?? ''));
            if ($code === '') $lineErrors[] = 'Code is required';
            if ($name === '') $lineErrors[] = 'Name is required';
            if ($code !== '' && DB::table($table)->where('company_id', $companyId)->where('code', $code)->exists()) {
                $lineErrors[] = "Duplicate code: {$code}";
            }
            foreach ($lineErrors as $error) $errors[] = ['line' => $line, 'error' => $error];
            if (!$lineErrors) $preview[] = ['line' => $line, 'row' => $data];
        }
        fclose($handle);
        return ['valid' => empty($errors), 'preview' => $preview, 'errors' => $errors];
    }

    public function importCsv(int $companyId, string $table, string $csvPath, int $actorId): array
    {
        $validation = $this->validateCsv($companyId, $table, $csvPath);
        if (!$validation['valid']) throw new DomainException('Fix all validation errors before import');
        $imported = 0;
        DB::transaction(function () use ($companyId, $table, $validation, $actorId, &$imported) {
            foreach ($validation['preview'] as $item) {
                $row = $item['row'];
                $insert = ['company_id' => $companyId, 'code' => trim($row['code']), 'name' => trim($row['name']), 'is_active' => 1];
                if (isset($row['tax_no'])) $insert['tax_no'] = trim((string)$row['tax_no']);
                if (isset($row['rate']) && is_numeric($row['rate'])) $insert['rate'] = (float)$row['rate'];
                $entityId = DB::table($table)->insertGetId($insert);
                DB::table('master_change_logs')->insert(['company_id'=>$companyId,'entity_type'=>$table,'entity_id'=>$entityId,'actor_id'=>$actorId,'action'=>'import','after_json'=>json_encode($insert),'created_at'=>now()]);
                $imported++;
            }
        });
        return ['imported' => $imported];
    }
}
