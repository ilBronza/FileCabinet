<?php

namespace IlBronza\FileCabinet\Offline;

use IlBronza\FileCabinet\Models\Dossier;
use IlBronza\FileCabinet\Models\Dossierrow;
use IlBronza\FileCabinet\Models\Formrow;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;

class OfflineSync
{
    public const TABLE = 'filecabinets__offline_sync_receipts';

    public function __construct(protected OfflineQuestionnaire $questionnaire, protected OfflineAccess $access) {}

    public function upload(Dossier $dossier, array $input, UploadedFile $file) : array
    {
        abort(422, 'Questo fascicolo non supporta gli allegati offline.');
    }

    public function apply(Dossier $dossier, array $input) : array
    {
        $this->access->authorize($dossier);
        abort_unless(hash_equals($this->access->owner(), $input['owner']), 403);
        $connection = $dossier->getConnection();

        return $connection->transaction(function () use ($dossier, $input, $connection) {
            // Serialize offline operations for this dossier, including retries of a committed request.
            $dossier = $dossier->newQuery()->lockForUpdate()->findOrFail($dossier->getKey());
            $this->access->authorize($dossier);
            $receiptId = $this->questionnaire->hash([$input['owner'], $dossier->getKey(), $input['operation_id']]);
            $requestHash = $this->questionnaire->hash($input);
            $receipt = $connection->table(self::TABLE)->where('id', $receiptId)->first();
            if ($receipt)
            {
                abort_unless(hash_equals($receipt->request_hash, $requestHash), 409, 'Identificativo di invio già utilizzato.');
                $response = json_decode($receipt->response, true, 512, JSON_THROW_ON_ERROR);
                // Do not return cached field values after a field-level revocation.
                foreach (array_merge([$input], $input['related'] ?? []) as $answer)
                    $this->authorizeRow($dossier->dossierrows()->findOrFail($answer['row_id']));
                return $response;
            }

            $inputs = array_merge([$input], $input['related'] ?? []);
            abort_unless(count(array_unique(array_column($inputs, 'row_id'))) === count($inputs), 422);
            $rows = $fields = $answers = [];
            $conflict = false;
            foreach ($inputs as $answer)
            {
                $row = $dossier->dossierrows()->without('formrow')->lockForUpdate()->findOrFail($answer['row_id']);
                $formrow = Formrow::getProjectClassName()::query()->lockForUpdate()->findOrFail($row->formrow_id);
                $row->setRelation('formrow', $formrow);
                $row->setRelation('dossier', $dossier);
                $this->authorizeRow($row);
                $field = $this->questionnaire->field($row);
                $conflict = $conflict || ! hash_equals($field['schema'], $answer['schema']) || ! hash_equals($field['revision'], $answer['revision']);
                $rows[$answer['row_id']] = $row;
                $fields[$answer['row_id']] = $field;
                $answers[$answer['row_id']] = $answer['value'];
            }

            if ($conflict)
                throw new HttpResponseException(response()->json([
                    'message' => 'Il campo è cambiato sul server. Scegliere quale risposta conservare.',
                    'field' => $fields[$input['row_id']],
                    'fields' => array_values($fields),
                ], 409));

            foreach ($fields as $field)
                abort_unless($field['editable'], 422, 'Questo campo richiede la compilazione online.');
            $this->storeAnswers($dossier, $rows, $answers);
            // Completion queries must see the dossier's persisted population status.
            foreach ($dossier->filecabinets()->get() as $cabinet)
                $cabinet->checkPopulation();
            $response = [
                'operation_id' => $input['operation_id'],
                'field' => $this->questionnaire->field($rows[$input['row_id']]->fresh('formrow')),
                'fields' => $this->responseFields($dossier, array_keys($rows)),
            ];
            $connection->table(self::TABLE)->insert([
                'id' => $receiptId,
                'request_hash' => $requestHash,
                'response' => json_encode($response, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return $response;
        });
    }

    protected function storeAnswers(Dossier $dossier, array $rows, array $answers) : void
    {
        foreach ($rows as $id => $row)
        {
            $field = $this->questionnaire->field($row);
            $value = $answers[$id];
            $rules = $row->getFormfieldRules();
            $validation = ['value' => $rules];
            if ($field['type'] === 'multipleSelect')
            {
                // The legacy row stores JSON text; validate each choice before encoding it.
                $validation['value'] = array_values(array_filter($rules, fn ($rule) => ! is_string($rule) || ! str_starts_with($rule, 'in:')));
                $validation['value.*'] = ['string', Rule::in(array_column($field['options'], 'value'))];
            }
            Validator::make(['value' => $value], $validation)->validate();
            if ($field['type'] === 'multipleSelect' && $value !== null)
                $value = json_encode(array_values($value), JSON_THROW_ON_ERROR);
            elseif ($field['type'] === 'datetime' && $value !== null)
                $value = str_replace('T', ' ', $value);

            abort_unless($row->storeRowValue($value), 500, 'Salvataggio non riuscito.');
        }
        $dossier->unsetRelation('dossierrows');
        $dossier->touch();
    }

    protected function authorizeRow(Dossierrow $row) : void
    {
        abort_unless(\IlBronza\FileCabinet\Helpers\HierarchyAccess::allows($row, 'write'), 403);
    }

    protected function responseFields(Dossier $dossier, array $ids) : array
    {
        return $dossier->dossierrows()->whereKey($ids)->get()
            ->map(fn ($row) => $this->questionnaire->field($row))->values()->all();
    }
}
