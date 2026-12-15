<?php

use App\Support\FirebaseCredentials;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Older versions stored the Firebase Admin service account at public/push-configurations/firebase.json,
     * which is downloadable by anyone. Move a real key to private storage and delete the public copy.
     */
    public function up()
    {
        FirebaseCredentials::secureLegacyFile();
    }

    public function down()
    {
        // The key is deliberately never moved back into the web root.
    }
};
