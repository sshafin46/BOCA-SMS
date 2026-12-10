<?php

namespace Boca\Sms\Console;

use Boca\Sms\Models\AuditEvent;
use Boca\Sms\Models\Automation;
use Boca\Sms\Models\Conversation;
use Boca\Sms\Models\Message;
use Boca\Sms\Models\Patient;
use Boca\Sms\Models\Prescription;
use Boca\Sms\Models\Setting;
use Boca\Sms\Models\Template;
use Boca\Sms\Models\UserRole;
use Boca\Sms\Services\Messenger;
use Boca\Sms\Support\Clock;
use Boca\Sms\Support\PickupCode;
use Boca\Sms\Support\Segments;
use Boca\Sms\Support\Text;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Fills the SMS tables with sample patients, templates and months of messages.
 * Wipes all sms_* data first. Never run it on the live PMP database.
 */
class SeedDemo extends Command
{
    protected $signature = 'sms:seed-demo {--patients=250 : Extra random patients} {--days=90 : Days of message history} {--force : Allow in production}';
    protected $description = 'Load sample SMS data (wipes existing sms_* tables)';

    public const MAIN_USER = 'abdul';
    public const MAIN_PASSWORD = 'ph@rmacy01';
    public const STAFF_PASSWORD = 'demo-pass-2026';

    private array $users = [];
    private $rnd;

    public function handle(Messenger $messenger): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('This wipes the SMS tables. Refusing to run in production without --force.');

            return self::FAILURE;
        }
        mt_srand(7);
        $now = now();

        DB::transaction(function () use ($messenger, $now) {
            foreach (['sms_audit_events', 'sms_messages', 'sms_conversations', 'sms_prescriptions', 'sms_automations', 'sms_templates', 'sms_patients', 'sms_user_roles', 'sms_settings'] as $t) {
                DB::table($t)->delete();
            }
            Setting::forget();
            Setting::current();
            $this->createUsers();
            $tpl = $this->createTemplates();
            $this->createAutomations($tpl);
            [$named, $extra] = $this->createPatients($now);
            $this->createHistory($named, $extra, $tpl, $now);
            $this->createLiveConversations($messenger, $named, $extra, $tpl, $now);
        });

        $this->info(sprintf('Sample data loaded: %d patients, %d prescriptions, %d conversations, %d messages, %d days of history.',
            Patient::count(), Prescription::count(), Conversation::count(), Message::count(), $this->option('days')));
        $this->line('Log in as  '.self::MAIN_USER.' / '.self::MAIN_PASSWORD.'  (manager)');
        $this->line('Other staff (password '.self::STAFF_PASSWORD.'): mchen, dkim (pharmacists), jrivera, sperez, tnguyen (technicians), rbanks (manager)');

        return self::SUCCESS;
    }

    private function pick(array $a)
    {
        return $a[array_rand($a)];
    }

    private function weighted(array $pairs)
    {
        $x = mt_rand() / mt_getrandmax();
        $acc = 0;
        foreach ($pairs as [$value, $w]) {
            $acc += $w;
            if ($x <= $acc) {
                return $value;
            }
        }

        return end($pairs)[0];
    }

    // ------------------------------------------------------------------ users

    private function createUsers(): void
    {
        $model = config('auth.providers.users.model');
        $staff = [
            [self::MAIN_USER, 'Abdul', 'manager'], ['jrivera', 'Jamie Rivera', 'technician'], ['mchen', 'Mei Chen', 'pharmacist'],
            ['sperez', 'Sofia Perez', 'technician'], ['dkim', 'Daniel Kim', 'pharmacist'], ['tnguyen', 'Tam Nguyen', 'technician'],
            ['rbanks', 'Rachel Banks', 'manager'],
        ];
        $table = (new $model)->getTable();
        foreach ($staff as [$username, $name, $role]) {
            $email = "$username@boca.test";
            $user = $model::query()->where('email', $email)->first() ?? new $model;
            $attrs = ['name' => $name, 'email' => $email,
                'password' => Hash::make($username === self::MAIN_USER ? self::MAIN_PASSWORD : self::STAFF_PASSWORD)];
            if (Schema::hasColumn($table, 'username')) {
                $attrs['username'] = $username;
            }
            $user->forceFill($attrs)->save();
            UserRole::updateOrCreate(['user_id' => $user->getKey()], ['role' => $role]);
            $this->users[$username] = $user;
        }
    }

    // ------------------------------------------------------------------ templates

    private function createTemplates(): array
    {
        $rows = [
            ['Pickup', 'Ready for pickup', 'rx', 'active', 'Hi {first_name}, your {rx_count} prescription(s) are ready for pickup at BOCA Pharmacy, 1070 Southern Blvd. Questions? Call {store_phone}.', 'Hola {first_name}, sus {rx_count} receta(s) están listas para recoger en BOCA Pharmacy, 1070 Southern Blvd. ¿Preguntas? Llame al {store_phone}.'],
            ['Pickup', 'Pickup code', 'rx', 'active', 'Hi {first_name}, your BOCA Pharmacy pickup code is {pickup_code}. Show it at the counter.', 'Hola {first_name}, su código de recogida de BOCA Pharmacy es {pickup_code}. Muéstrelo en el mostrador.'],
            ['Pickup', 'Not picked up', 'rx', 'active', "Hi {first_name}, your prescription(s) are still waiting at BOCA Pharmacy. Reply YES to keep them ready or CALL and we'll phone you.", 'Hola {first_name}, sus recetas siguen esperando en BOCA Pharmacy. Responda YES para mantenerlas listas o CALL y le llamaremos.'],
            ['Refills', 'Refill due', 'rx', 'active', "Hi {first_name}, your refill is due soon. Reply REFILL and we'll prepare it.", 'Hola {first_name}, pronto le toca su resurtido. Responda REFILL y lo prepararemos.'],
            ['eRx', 'New prescription received', 'rx', 'active', "Hi {first_name}, we received a new prescription from your doctor. Reply YES and we'll start preparing it.", 'Hola {first_name}, recibimos una nueva receta de su médico. Responda YES y empezaremos a prepararla.'],
            ['Calls', 'Missed call', 'rx', 'active', 'Hi, this is BOCA Pharmacy. We missed your call. Reply here or call us at {store_phone}.', 'Hola, le habla BOCA Pharmacy. No pudimos contestar su llamada. Responda aquí o llámenos al {store_phone}.'],
            ['Calls', 'After the call', 'rx', 'active', 'Thanks for talking with BOCA Pharmacy today. Reply here if you need anything else.', 'Gracias por hablar con BOCA Pharmacy hoy. Responda aquí si necesita algo más.'],
            ['Verification', 'Confirm name and date of birth', 'rx', 'active', 'To help you, please reply with your full name and date of birth.', 'Para ayudarle, responda con su nombre completo y fecha de nacimiento.'],
            ['Insurance', 'Insurance ID needed', 'rx', 'active', 'Hi {first_name}, this is {staff_name} at BOCA Pharmacy. We need your Medicaid ID to bill your prescription. Reply with a photo of your card or call {store_phone}.', 'Hola {first_name}, le habla {staff_name} de BOCA Pharmacy. Necesitamos su número de Medicaid para su receta. Envíe una foto de su tarjeta o llame al {store_phone}.'],
            ['Delivery', 'Confirm delivery address', 'rx', 'active', 'Hi {first_name}, this is {staff_name} at BOCA Pharmacy. Can we deliver to the same address as last time? Reply YES or NO.', 'Hola {first_name}, le habla {staff_name} de BOCA Pharmacy. ¿Podemos entregar en la misma dirección de la última vez? Responda YES o NO.'],
            ['Delivery', 'Out for delivery', 'rx', 'active', 'Hi {first_name}, your order is out for delivery and should arrive today. Questions? Call {store_phone}.', 'Hola {first_name}, su pedido va en camino y debe llegar hoy. ¿Preguntas? Llame al {store_phone}.'],
            ['Delivery', 'Delivery scheduled', 'rx', 'active', 'Hi {first_name}, your prescription(s) are scheduled for delivery in 24-48 hours. Questions? Call {store_phone}.', 'Hola {first_name}, su entrega está programada en 24-48 horas. ¿Preguntas? Llame al {store_phone}.'],
            ['General', 'Store hours (after hours)', 'rx', 'active', "BOCA Pharmacy is closed now. Hours: Mon-Fri 9 AM-8 PM, Sat 10 AM-5 PM. We'll reply when we open.", 'BOCA Pharmacy está cerrada ahora. Horario: lun-vie 9 AM-8 PM, sáb 10 AM-5 PM. Le responderemos al abrir.'],
            ['Marketing', 'Weekly health tip', 'marketing', 'active', 'Health tip from BOCA Pharmacy: sipping water through the day helps your kidneys. Reply STOP to opt out.', 'Consejo de BOCA Pharmacy: tomar agua durante el día ayuda a sus riñones. Responda STOP para no recibir más.'],
            ['General', 'Test template', 'rx', 'draft', 'Test message, do not send.', null],
            ['Pickup', 'RpH Not Verified', 'rx', 'archived', 'DELETE', null, 'Its whole text was "DELETE", so staff could send that word to a patient.'],
            ['Pickup', 'Invitation to Pick Up - English', 'rx', 'archived', 'Delete', null, 'Its whole text was "Delete".'],
            ['Insurance', 'FU - Insurance ID', 'rx', 'archived', "Hi PATIENT'S_NAME, I'm NAME with Boca Pharmacy Group. I tried to reach you via call to confirm your Medicaid insurance ID as we need it to bill and provide you your medications.", null, 'Duplicate of "Insurance ID needed". Its placeholders were never filled in.'],
            ['eRx', 'ERX - Eng & Spn', 'rx', 'archived', 'Hello, We have received new prescription(s) from your clinic. Please confirm so we can start preparing them for pickup. Thank you. Hola, Hemos recibido nueva(s) receta(s) de su clínica. Por favor confirme para que podamos comenzar a prepararlas para recoger. Gracias.', null, 'English and Spanish in one text cost about 5 segments. Replaced by separate EN and ES versions.'],
            ['Delivery', 'Brittany', 'rx', 'archived', 'Hey this is Brittany from Boca Pharmacy i wanted to schedule your delivery, please confirm if i can send it out to the same address as last month? Thank you!', null, 'Personal copy with a staff name typed in. Replaced by "Confirm delivery address" with {staff_name}.'],
        ];
        $out = [];
        foreach ($rows as $r) {
            $out[$r[1]] = Template::create(['group' => $r[0], 'name' => $r[1], 'kind' => $r[2], 'status' => $r[3],
                'body_en' => $r[4], 'body_es' => $r[5], 'archived_reason' => $r[6] ?? null]);
        }

        return $out;
    }

    private function createAutomations(array $tpl): void
    {
        foreach ([
            ['ready_for_pickup', 'Ready for pickup', 'Waits for the merge window, then sends one text per patient covering all their ready prescriptions.', 'Pharmacist verifies a prescription (status Ready)', false, 'Ready for pickup'],
            ['not_picked_up', 'Not picked up', 'Reminds on day 3 and day 7, then stops so staff can call.', 'Ready for 3 days and not picked up', false, 'Not picked up'],
            ['after_hours', 'After-hours reply', 'Sends store hours once per night. The conversation stays in Needs reply for the morning.', 'Patient texts while the store is closed', false, 'Store hours (after hours)'],
            ['keywords', 'Opt-out keywords', 'Required by carriers. STOP, START and HELP update consent and reply automatically.', 'Patient texts STOP, START or HELP', true, null],
        ] as [$key, $name, $desc, $trigger, $locked, $t]) {
            Automation::create(['key' => $key, 'name' => $name, 'description' => $desc, 'trigger' => $trigger,
                'enabled' => true, 'locked' => $locked, 'template_id' => $t ? $tpl[$t]->id : null]);
        }
    }

    // ------------------------------------------------------------------ patients

    private const NAMED = [
        'maria' => ['Maria', 'Gonzalez', '+13475550142', 'es', '1968-03-14', true, true, false, false],
        'james' => ['James', 'Carter', '+17185550119', 'en', '1955-07-02', true, false, true, false],
        'ana' => ['Ana', 'Ramirez', '+17185550167', 'es', '1979-11-23', true, false, false, true],
        'luis' => ['Luis', 'Peralta', '+16465550174', 'es', '1961-01-09', true, true, false, false],
        'robert' => ['Robert', 'Lee', '+19175550125', 'en', '1949-05-30', true, false, false, false],
        'grace' => ['Grace', 'Okafor', '+13475550191', 'en', '1987-09-17', true, true, true, false],
        'daniel' => ['Daniel', 'Brooks', '+19295550133', 'en', '1972-12-05', true, false, false, false],
        'sofia' => ['Sofia', 'Mendez', '+16465550158', 'es', '1990-04-11', true, true, false, false],
        'carlos' => ['Carlos', 'Diaz', '+13475550186', 'es', '1966-02-21', true, false, false, false],
        'emily' => ['Emily', 'Walsh', '+17185550102', 'en', '1983-08-08', true, false, true, false],
        'hector' => ['Hector', 'Ruiz', '+19175550177', 'es', '1958-06-16', true, true, false, false],
        'carmen' => ['Carmen', 'Ortiz', '+19295550140', 'es', '1970-10-02', true, false, false, false],
    ];

    // patient, rx, status, hours since change, already notified
    private const NAMED_RX = [
        ['maria', '1451688', 'ready', 2, true], ['maria', '1451687', 'ready', 2, true], ['ana', '1445198', 'ready', 1.5, true],
        ['robert', '1449981', 'ready', 3, true], ['carlos', '1452390', 'ready', 2.5, true], ['carlos', '1452391', 'ready', 2.5, true],
        ['carlos', '1452392', 'ready', 2.5, true], ['hector', '1452415', 'ready', 2.5, true], ['hector', '1452416', 'ready', 2.5, true],
        ['emily', '1452402', 'ready', 0.5, false], ['carmen', '1452433', 'ready', 0.4, false], ['luis', '1452210', 'ready', 0.6, false],
        ['sofia', '1439876', 'ready', 100, true], ['emily', '1441002', 'ready', 98, true], ['hector', '1440555', 'ready', 120, true],
        ['hector', '1440556', 'ready', 120, true], ['robert', '1438890', 'ready', 110, true], ['james', '1447333', 'refill_due', 20, false],
        ['grace', '1436677', 'refill_due', 30, false], ['daniel', '1437790', 'refill_due', 26, false], ['carlos', '1435561', 'refill_due', 24, false],
        ['grace', '1450032', 'out_for_delivery', 3, false], ['daniel', '1452301', 'insurance_hold', 22, false], ['sofia', '1450877', 'picked_up', 23, false],
    ];

    private const FIRST_ES = ['José', 'Luz', 'Rosa', 'Juan', 'Carmen', 'Miguel', 'Ana', 'Pedro', 'Yesenia', 'Rafael', 'Altagracia', 'Ramón', 'Milagros', 'Francisco', 'Yolanda', 'Héctor', 'Dominga', 'Wilfredo', 'Marisol', 'Ángel', 'Esperanza', 'Julio', 'Leticia', 'Manuel', 'Daisy', 'Felipe', 'Ivelisse', 'Andrés', 'Gladys', 'Víctor', 'Mercedes', 'Elvin'];
    private const FIRST_EN = ['James', 'Linda', 'Michael', 'Patricia', 'Kevin', 'Tanya', 'Andre', 'Keisha', 'Brian', 'Monique', 'David', 'Shanice', 'Robert', 'Denise', 'Malik', 'Grace', 'Tyrone', 'Jasmine', 'Chris', 'Nicole', 'Emeka', 'Aisha', 'Wei', 'Priya', 'Samuel', 'Fatoumata', 'Kenneth', 'Latoya', 'Omar', 'Brenda', 'Ibrahim', 'Karen'];
    private const LAST_ES = ['Rodríguez', 'Martínez', 'Santos', 'Reyes', 'Pérez', 'Rosario', 'Vásquez', 'Peña', 'Cruz', 'Jiménez', 'Almonte', 'Guzmán', 'Tavárez', 'Batista', 'Mejía', 'Polanco', 'Castillo', 'Núñez', 'Abreu', 'Feliz', 'Ortega', 'Herrera', 'Morales', 'Valdez', 'De la Cruz', 'Familia', 'Encarnación', 'Ventura'];
    private const LAST_EN = ['Johnson', 'Williams', 'Brown', 'Jackson', 'Davis', 'Harris', 'Thomas', 'Robinson', 'Walker', 'Lewis', 'Okafor', 'Diallo', 'Mensah', 'Chen', 'Patel', 'Kim', 'Murphy', "O'Brien", 'Smith', 'Taylor', 'Washington', 'Coleman', 'Bennett', 'Hughes', 'Adeyemi', 'Traoré', 'Singh', 'Wright'];
    private const FACILITIES = [['Bronx · 1070 Southern Blvd', 0.6], ['Washington Heights · sample store', 0.25], ['Jackson Heights · sample store', 0.15]];

    private function createPatients($now): array
    {
        $named = [];
        $i = 0;
        foreach (self::NAMED as $key => [$f, $l, $phone, $lang, $dob, $sms, $wa, $mkt, $land]) {
            $named[$key] = Patient::create(['first_name' => $f, 'last_name' => $l, 'phone' => $phone, 'language' => $lang, 'dob' => $dob,
                'sms_consent' => $sms, 'whatsapp_consent' => $wa, 'marketing_consent' => $mkt, 'is_landline' => $land, 'pmp_id' => (string) (10000 + 731 * $i++)]);
        }
        $named['robert']->update(['opted_out_at' => $now->copy()->subDays(3)]);
        foreach (self::NAMED_RX as [$key, $rx, $status, $hours, $notified]) {
            $changed = $now->copy()->subMinutes((int) ($hours * 60));
            Prescription::create(['patient_id' => $named[$key]->id, 'rx_number' => $rx, 'status' => $status, 'status_changed_at' => $changed,
                'notified_ready_at' => $notified ? $changed->copy()->addMinutes(10) : null]);
        }

        // Extra random patients with fictional 555 numbers.
        $used = Patient::pluck('phone')->all();
        $used[] = '+19295550188';
        for ($n = 190; $n < 195; $n++) {
            $used[] = '+1646555'.sprintf('%04d', $n);
        }
        $numbers = [];
        foreach (['347', '718', '646', '917', '929'] as $area) {
            for ($n = 100; $n < 200; $n++) {
                $num = "+1{$area}5550".sprintf('%03d', $n);
                if (! in_array($num, $used, true)) {
                    $numbers[] = $num;
                }
            }
        }
        shuffle($numbers);
        $count = min((int) $this->option('patients'), count($numbers));
        $rows = [];
        for ($k = 0; $k < $count; $k++) {
            $spanish = mt_rand(0, 99) < 60;
            $last = $this->pick($spanish ? self::LAST_ES : self::LAST_EN);
            if ($spanish && mt_rand(0, 99) < 40) {
                $last .= ' '.$this->pick(self::LAST_ES);
            }
            $rows[] = [
                'first_name' => $this->pick($spanish ? self::FIRST_ES : self::FIRST_EN), 'last_name' => $last,
                'phone' => $numbers[$k], 'language' => $spanish && mt_rand(0, 99) < 85 ? 'es' : 'en',
                'dob' => sprintf('%04d-%02d-%02d', mt_rand(1938, 2004), mt_rand(1, 12), mt_rand(1, 28)),
                'sms_consent' => mt_rand(0, 99) < 96, 'whatsapp_consent' => mt_rand(0, 99) < 35, 'marketing_consent' => mt_rand(0, 99) < 30,
                'is_landline' => mt_rand(0, 99) < 3, 'opted_out_at' => mt_rand(0, 99) < 4 ? $now->copy()->subDays(mt_rand(1, 80)) : null,
                'pmp_id' => (string) (20000 + $k), 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            Patient::insert($chunk);
        }
        $extra = Patient::where('pmp_id', '>=', '20000')->get();

        $rx = 1460000;
        $statuses = [['picked_up', 0.46], ['in_process', 0.12], ['ready_new', 0.05], ['ready_today', 0.08], ['ready_old', 0.09],
            ['refill_due', 0.11], ['out_for_delivery', 0.05], ['insurance_hold', 0.04]];
        $rxRows = [];
        foreach ($extra as $p) {
            foreach (range(1, $this->pick([1, 1, 2, 2, 3, 4])) as $_) {
                $rx += mt_rand(1, 40);
                $kind = $this->weighted($statuses);
                $row = ['patient_id' => $p->id, 'rx_number' => (string) $rx, 'facility' => $this->weighted(self::FACILITIES),
                    'notified_ready_at' => null, 'reminder_count' => 0, 'created_at' => $now, 'updated_at' => $now];
                if ($kind === 'ready_new') {
                    $row += ['status' => 'ready', 'status_changed_at' => $now->copy()->subMinutes(mt_rand(15, 90))];
                } elseif ($kind === 'ready_today') {
                    $changed = $now->copy()->subMinutes(mt_rand(60, 480));
                    $row = array_merge($row, ['status' => 'ready', 'status_changed_at' => $changed, 'notified_ready_at' => $changed->copy()->addMinutes(10)]);
                } elseif ($kind === 'ready_old') {
                    $changed = $now->copy()->subDays(mt_rand(3, 12))->subHours(mt_rand(0, 8));
                    $row = array_merge($row, ['status' => 'ready', 'status_changed_at' => $changed, 'notified_ready_at' => $changed->copy()->addMinutes(10), 'reminder_count' => $this->pick([0, 0, 1])]);
                } else {
                    $row += ['status' => $kind, 'status_changed_at' => $now->copy()->subDays(mt_rand(0, 40))->subHours(mt_rand(0, 20))];
                }
                $rxRows[] = $row;
            }
        }
        foreach (array_chunk($rxRows, 200) as $chunk) {
            Prescription::insert($chunk);
        }

        return [$named, $extra];
    }

    // ------------------------------------------------------------------ history

    private array $convCache = [];

    private function conv(Patient $p, string $channel = 'sms'): Conversation
    {
        return $this->convCache[$p->id.$channel] ??= Conversation::firstOrCreate(['phone' => $p->phone, 'channel' => $channel], ['patient_id' => $p->id]);
    }

    private const QUESTIONS = [
        'en' => ['Is my prescription ready?', 'Can my daughter pick it up for me?', 'What time do you close today?', 'Do you deliver to 10459?', 'I need a refill please', 'My insurance changed, what do I need to send you?', 'Can I pay with my HSA card?', 'Running late, can you hold it until tomorrow?', 'Did my doctor send the new script?', 'How much is the copay?'],
        'es' => ['¿Ya está lista mi receta?', '¿Mi hija la puede recoger por mí?', '¿A qué hora cierran hoy?', '¿Hacen entregas a domicilio?', 'Necesito un resurtido por favor', 'Cambié de seguro, ¿qué les tengo que mandar?', 'Voy tarde, ¿me la guardan hasta mañana?', '¿El doctor mandó la receta nueva?', '¿Cuánto es el copago?', '¿Tienen la vacuna de la gripe?'],
    ];
    private const THANKS = ['en' => ['Thanks!', 'OK', 'Ok thank you', 'Got it', 'Will pick up tomorrow'], 'es' => ['Gracias', 'Ok gracias', 'Voy mañana', 'Perfecto', 'Dios le bendiga']];
    private const REPLIES = [
        'en' => ["Yes, it's ready at the counter.", 'Yes, anyone with your name and date of birth can pick it up.', 'We close at 8 PM today.', "We'll hold it until tomorrow, no problem.", 'Your copay is $0 this time.', "We'll text you as soon as it's ready."],
        'es' => ['Sí, ya está lista en el mostrador.', 'Sí, con su nombre y fecha de nacimiento la pueden recoger.', 'Cerramos a las 8 PM hoy.', 'Se la guardamos hasta mañana, no hay problema.', 'Su copago es $0 esta vez.', 'Le avisamos por texto cuando esté lista.'],
    ];
    private const FAILURES = [['Phone unreachable or switched off (code 30003).', 0.5], ['Unknown number or number no longer active (code 30005).', 0.3], ['Carrier filtered the message as spam (code 30007).', 0.2]];

    private function msgRow(Conversation $c, string $dir, string $body, $at, array $extra = []): array
    {
        $info = $dir === 'out' ? Segments::count($body) : ['segments' => 0, 'encoding' => null];

        return array_merge(['conversation_id' => $c->id, 'direction' => $dir, 'body' => $body, 'status' => $dir === 'in' ? 'received' : 'delivered',
            'error' => null, 'provider_sid' => null, 'sent_by' => null, 'source' => null, 'template_id' => null, 'kind' => null, 'rx_count' => 0,
            'segments' => $info['segments'], 'encoding' => $info['encoding'], 'scheduled_for' => null, 'pickup_code' => null, 'created_at' => $at, 'updated_at' => $at], $extra);
    }

    private function createHistory(array $named, $extra, array $tpl, $now): void
    {
        $everyone = collect($named)->values()->concat($extra);
        $textable = $everyone->filter(fn ($p) => ! $p->is_landline && $p->sms_consent && ! $p->opted_out)->values()->all();
        $staff = array_values($this->users);
        $kinds = [[['Ready for pickup', 'automation'], 0.42], [['Not picked up', 'automation'], 0.17], [['Out for delivery', 'automation'], 0.11],
            [['Delivery scheduled', 'manual'], 0.04], [['New prescription received', 'manual'], 0.06], [['Refill due', 'automation'], 0.06],
            [['Insurance ID needed', 'manual'], 0.03], [['Missed call', 'automation'], 0.04], [['Manual', 'manual'], 0.04], [['Weekly health tip', 'bulk'], 0.03]];
        $rows = [];
        for ($day = (int) $this->option('days'); $day >= 1; $day--) {
            $base = Clock::local($now->copy()->subDays($day));
            $wd = $base->dayOfWeek;
            $count = $wd === 0 ? mt_rand(8, 14) : ($wd === 6 ? mt_rand(28, 45) : mt_rand(55, 85));
            for ($i = 0; $i < $count; $i++) {
                $p = $this->pick($textable);
                [$kind, $source] = $this->weighted($kinds);
                if ($kind === 'Weekly health tip' && ! $p->marketing_consent) {
                    [$kind, $source] = ['Ready for pickup', 'automation'];
                }
                $channel = $p->whatsapp_consent && mt_rand(0, 99) < 30 ? 'whatsapp' : 'sms';
                $c = $this->conv($p, $channel);
                $t = $tpl[$kind] ?? null;
                $user = $this->pick($staff);
                $rxCount = 1;
                if ($kind === 'Ready for pickup') {
                    $rxCount = $this->pick([1, 1, 1, 1, 2, 2, 3, 4]);
                    $body = Text::fill($t->body($p->language), $p, $user, ['rx_count' => (string) $rxCount, 'first_name' => $p->first_name]);
                } elseif ($kind === 'Manual') {
                    [$body, $rxCount] = [$this->pick(self::REPLIES[$p->language]), 0];
                } else {
                    $body = Text::fill($t->body($p->language), null, $user, ['first_name' => $p->first_name]);
                    $rxCount = in_array($kind, ['Missed call', 'Weekly health tip'], true) ? 0 : 1;
                }
                $failed = mt_rand(0, 999) < 30;
                $when = $base->copy()->setTime($this->pick([9, 10, 10, 11, 11, 12, 13, 14, 15, 16, 17, 18, 19]), mt_rand(0, 59), mt_rand(0, 59))->setTimezone(config('app.timezone', 'UTC'));
                [$body, $code] = PickupCode::apply($body, $p, $when);
                $rows[] = $this->msgRow($c, 'out', $body, $when, [
                    'status' => $failed ? 'failed' : ($channel === 'whatsapp' && mt_rand(0, 9) < 7 ? 'read' : 'delivered'),
                    'error' => $failed ? $this->weighted(self::FAILURES) : null, 'source' => $source,
                    'sent_by' => in_array($source, ['manual', 'bulk'], true) ? $user->getKey() : null,
                    'template_id' => $t?->id, 'kind' => $kind, 'rx_count' => $rxCount, 'pickup_code' => $code]);
                if ($failed || mt_rand(0, 99) > 45) {
                    continue;
                }
                $got = $when->copy()->addMinutes(mt_rand(1, 120));
                $question = mt_rand(0, 99) < 40;
                $rows[] = $this->msgRow($c, 'in', $this->pick($question ? self::QUESTIONS[$p->language] : self::THANKS[$p->language]), $got);
                if ($question && mt_rand(0, 99) < 92) {
                    $rows[] = $this->msgRow($c, 'out', $this->pick(self::REPLIES[$p->language]), $got->copy()->addMinutes($this->pick([2, 4, 6, 9, 12, 15, 20, 35, 60])),
                        ['source' => 'manual', 'sent_by' => $this->pick($staff)->getKey(), 'kind' => 'Manual']);
                }
            }
        }
        foreach ($extra->filter(fn ($p) => $p->opted_out) as $p) {
            $c = $this->conv($p);
            $at = $p->opted_out_at;
            $rows[] = $this->msgRow($c, 'in', 'STOP', $at);
            $rows[] = $this->msgRow($c, 'out', "You're unsubscribed from BOCA Pharmacy texts. Reply START to resubscribe.", $at->copy()->addSeconds(5), ['source' => 'keyword', 'kind' => 'STOP confirmation']);
            $rows[] = $this->msgRow($c, 'system', "{$p->name} opted out. Texts to this number are now blocked.", $at->copy()->addSeconds(6), ['status' => null]);
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            Message::insert($chunk);
        }
        // Every historical conversation is closed, with its real last activity time.
        $last = Message::selectRaw('conversation_id, max(created_at) as last_at')->groupBy('conversation_id')->pluck('last_at', 'conversation_id');
        $lastIn = Message::where('direction', 'in')->selectRaw('conversation_id, max(created_at) as last_at')->groupBy('conversation_id')->pluck('last_at', 'conversation_id');
        foreach (Conversation::all() as $c) {
            $c->update(['is_open' => false, 'awaiting_reply' => false, 'unread' => 0, 'activity_at' => $last[$c->id] ?? $now->copy()->subDay(), 'last_inbound_at' => $lastIn[$c->id] ?? null]);
        }
    }

    // ------------------------------------------------------------------ today

    private function live(Conversation $c, string $dir, string $body, int $minutesAgo, array $extra = []): void
    {
        $at = now()->subMinutes($minutesAgo);
        Message::insert([$this->msgRow($c, $dir, $body, $at, $extra)]);
    }

    private function createLiveConversations(Messenger $m, array $p, $extra, array $tpl, $now): void
    {
        $ready = $tpl['Ready for pickup'];
        $me = $this->users[self::MAIN_USER]->getKey();
        $auto = fn ($t, $pt, $rx = 1, $status = 'delivered') => ['status' => $status, 'source' => 'automation', 'template_id' => $t->id, 'kind' => $t->name, 'rx_count' => $rx];

        $c = $this->conv($p['maria']);
        $this->live($c, 'out', Text::fill($ready->body_es, null, null, ['first_name' => 'Maria', 'rx_count' => '2']), 75, $auto($ready, $p['maria'], 2));
        $this->live($c, 'in', 'Gracias! Can I pick it up after 6?', 3);
        $this->live($c, 'note', 'Store closes 8 PM today. Both Rx are in bin B-14.', 1, ['status' => null, 'sent_by' => $this->users['jrivera']->getKey()]);
        $c->update(['awaiting_reply' => true, 'is_open' => true, 'unread' => 1, 'last_inbound_at' => $now->copy()->subMinutes(3), 'activity_at' => $now->copy()->subMinute(), 'assigned_to' => $me]);

        $c = $this->conv($p['grace'], 'whatsapp');
        $out = $tpl['Out for delivery'];
        $this->live($c, 'out', Text::fill($out->body_en, null, null, ['first_name' => 'Grace']), 160, $auto($out, $p['grace'], 1, 'read'));
        $this->live($c, 'in', 'Hi, what time will the driver come?', 24);
        $this->live($c, 'in', "I'm home until 2pm", 23);
        $c->update(['awaiting_reply' => true, 'is_open' => true, 'unread' => 2, 'last_inbound_at' => $now->copy()->subMinutes(23), 'activity_at' => $now->copy()->subMinutes(23)]);

        $c = Conversation::create(['phone' => '+19295550188', 'channel' => 'sms']);
        $this->live($c, 'in', 'Hi is my prescription ready? This is Carmen Ortiz, new phone', 30);
        $c->update(['awaiting_reply' => true, 'is_open' => true, 'unread' => 1, 'last_inbound_at' => $now->copy()->subMinutes(30), 'activity_at' => $now->copy()->subMinutes(30)]);

        $c = $this->conv($p['luis'], 'whatsapp');
        $this->live($c, 'in', 'Hola, ¿puedo pasar a buscar mi receta el sábado?', 30 * 60);
        $c->update(['awaiting_reply' => true, 'is_open' => true, 'last_inbound_at' => $now->copy()->subHours(30), 'activity_at' => $now->copy()->subHours(30)]);

        $c = $this->conv($p['daniel']);
        $ins = $tpl['Insurance ID needed'];
        $this->live($c, 'out', Text::fill($ins->body_en, null, null, ['first_name' => 'Daniel', 'staff_name' => 'Jamie']), 19 * 60 + 50,
            ['source' => 'manual', 'template_id' => $ins->id, 'kind' => $ins->name, 'sent_by' => $this->users['jrivera']->getKey(), 'rx_count' => 1]);
        $this->live($c, 'in', 'Sent you the picture of my card', 19 * 60);
        $c->update(['awaiting_reply' => true, 'is_open' => true, 'last_inbound_at' => $now->copy()->subHours(19), 'activity_at' => $now->copy()->subHours(19), 'assigned_to' => $this->users['jrivera']->getKey()]);

        $c = $this->conv($p['ana']);
        $this->live($c, 'out', Text::fill($ready->body_es, null, null, ['first_name' => 'Ana', 'rx_count' => '1']), 50,
            $auto($ready, $p['ana'], 1, 'failed') + ['error' => 'Landline. This number cannot receive texts (code 30006).']);
        $c->update(['is_open' => true, 'activity_at' => $now->copy()->subMinutes(50), 'assigned_to' => $me]);

        $c = $this->conv($p['robert']);
        $min = 3 * 24 * 60;
        $this->live($c, 'out', Text::fill($ready->body_en, null, null, ['first_name' => 'Robert', 'rx_count' => '1']), $min + 5, $auto($ready, $p['robert']));
        $this->live($c, 'in', 'STOP', $min);
        $this->live($c, 'out', "You're unsubscribed from BOCA Pharmacy texts. Reply START to resubscribe.", $min - 1, ['source' => 'keyword', 'kind' => 'STOP confirmation']);
        $this->live($c, 'system', 'Robert Lee opted out. Texts to this number are now blocked.', $min - 1, ['status' => null]);
        $c->update(['is_open' => false, 'activity_at' => $now->copy()->subDays(3)]);

        foreach ([['carlos', 3], ['hector', 2]] as [$key, $n]) {
            $c = $this->conv($p[$key]);
            $this->live($c, 'out', Text::fill($ready->body($p[$key]->language), null, null, ['first_name' => $p[$key]->first_name, 'rx_count' => (string) $n]), 140, $auto($ready, $p[$key], $n));
            $c->update(['activity_at' => $now->copy()->subMinutes(140)]);
        }

        // A busy inbox: more patients texting today.
        $pool = $extra->filter(fn ($x) => ! $x->opted_out && ! $x->is_landline && $x->sms_consent)->shuffle()->values();
        $staff = array_values($this->users);
        foreach ($pool->take(24) as $i => $pt) {
            $channel = $pt->whatsapp_consent && $i % 3 === 0 ? 'whatsapp' : 'sms';
            $c = $this->conv($pt, $channel);
            $mins = mt_rand(4, 7 * 60);
            if ($i % 2 === 0) {
                $this->live($c, 'out', Text::fill($ready->body($pt->language), null, null, ['first_name' => $pt->first_name, 'rx_count' => '1']), $mins + mt_rand(20, 200),
                    $auto($ready, $pt, 1, $channel === 'whatsapp' ? 'read' : 'delivered'));
            }
            $this->live($c, 'in', $this->pick(self::QUESTIONS[$pt->language]), $mins);
            $unread = 1;
            if ($i % 5 === 0) {
                $this->live($c, 'in', $this->pick(self::THANKS[$pt->language]), max(0, $mins - 1));
                $unread = 2;
            }
            if ($i % 6 === 1) {
                $this->live($c, 'note', $this->pick(['Checked PMP: insurance rejected, calling the plan.', 'Waiting on prior auth from the doctor\'s office.', 'Partial fill, rest arrives tomorrow.', 'Patient prefers calls after 5 PM.']),
                    max(0, $mins - 2), ['status' => null, 'sent_by' => $this->pick($staff)->getKey()]);
            }
            $c->update(['awaiting_reply' => true, 'is_open' => true, 'unread' => $i % 3 ? $unread : 0, 'last_inbound_at' => $now->copy()->subMinutes($mins),
                'activity_at' => $now->copy()->subMinutes($mins), 'assigned_to' => $i % 4 === 0 ? $this->pick($staff)->getKey() : null]);
        }

        // Unknown numbers texting in.
        foreach ([['Hi, this is the number for the pharmacy on Southern Blvd?', 45], ['Hola, soy la hija de Rosa Santos, ¿está lista la receta de mi mamá?', 95],
                  ['Do you take Fidelis insurance?', 140], ['Wrong number?', 260], ['Necesito hablar con el farmacéutico', 320]] as $n => [$text, $mins]) {
            $c = Conversation::create(['phone' => '+1646555'.sprintf('%04d', 190 + $n), 'channel' => 'sms']);
            $this->live($c, 'in', $text, $mins);
            $c->update(['awaiting_reply' => true, 'is_open' => true, 'unread' => 1, 'last_inbound_at' => $now->copy()->subMinutes($mins), 'activity_at' => $now->copy()->subMinutes($mins)]);
        }

        // Recent failures to follow up on.
        foreach ($pool->slice(30, 4) as $pt) {
            $c = $this->conv($pt);
            $mins = mt_rand(30, 400);
            $this->live($c, 'out', Text::fill($ready->body($pt->language), null, null, ['first_name' => $pt->first_name, 'rx_count' => '1']), $mins,
                $auto($ready, $pt, 1, 'failed') + ['error' => $this->weighted(self::FAILURES)]);
            $c->update(['is_open' => true, 'activity_at' => $now->copy()->subMinutes($mins)]);
        }

        // Texts scheduled for tomorrow morning.
        $tomorrow = Clock::local()->addDay()->setTime(9, 30)->setTimezone(config('app.timezone', 'UTC'));
        $sched = $tpl['Delivery scheduled'];
        foreach ($pool->slice(40, 3) as $pt) {
            $c = $this->conv($pt);
            $this->live($c, 'out', Text::fill($sched->body($pt->language), null, null, ['first_name' => $pt->first_name]), mt_rand(10, 200),
                ['status' => 'scheduled', 'scheduled_for' => $tomorrow, 'source' => 'manual', 'sent_by' => $this->pick($staff)->getKey(),
                 'template_id' => $sched->id, 'kind' => $sched->name, 'rx_count' => 1]);
        }

        foreach ($extra->random(min(6, $extra->count())) as $pt) {
            AuditEvent::create(['user_id' => $this->pick($staff)->getKey(), 'action' => 'Viewed full number', 'detail' => "{$pt->name} {$pt->phone}",
                'created_at' => $now->copy()->subMinutes(mt_rand(5, 3000))]);
        }
    }
}
