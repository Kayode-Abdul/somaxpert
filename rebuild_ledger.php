use App\Models\LedgerEntry;
use Illuminate\Support\Facades\DB;

$entries = LedgerEntry::orderBy('id', 'asc')->get();
$previousHash = null;

foreach ($entries as $entry) {
    if ($entry->action === 'DELETE') {
        $attributes = [];
    } else {
        $dbRow = DB::table($entry->table_name)->where('id', $entry->record_id)->first();
        $attributes = (array) $dbRow;
        $attributes = \Illuminate\Support\Arr::except($attributes, ['is_synced', 'last_modified_at', 'sync_id']);
    }
    
    ksort($attributes);
    $payload = json_encode($attributes);
    $recordHash = hash('sha256', $payload);

    $signaturePayload = $previousHash . $recordHash . $entry->action . $entry->table_name . $entry->record_id;
    $signature = hash_hmac('sha256', $signaturePayload, config('app.key'));

    $entry->update([
        'record_hash' => $recordHash,
        'previous_hash' => $previousHash,
        'signature' => $signature,
    ]);

    $previousHash = $signature;
}
echo "Ledger rebuilt successfully.\n";
