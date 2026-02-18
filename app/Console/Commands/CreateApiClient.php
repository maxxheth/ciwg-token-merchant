<?php

namespace App\Console\Commands;

use App\Models\ApiClient;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateApiClient extends Command
{
    /**
     * @var string
     */
    protected $signature = 'ledger:create-client {name : The name of the API client}';

    /**
     * @var string
     */
    protected $description = 'Create a new HMAC API client with a generated key/secret pair';

    public function handle(): int
    {
        $name = $this->argument('name');
        $key = Str::random(32);
        $secret = Str::random(64);

        $client = ApiClient::create([
            'name' => $name,
            'key' => $key,
            'secret' => $secret,
            'active' => true,
        ]);

        $this->info('API client created successfully!');
        $this->newLine();
        $this->table(
            ['Field', 'Value'],
            [
                ['Name', $client->name],
                ['Client ID', $client->id],
                ['Key', $key],
                ['Secret', $secret],
            ],
        );
        $this->newLine();
        $this->warn('⚠️  Save the secret now — it cannot be retrieved later.');

        return self::SUCCESS;
    }
}
