# SmartBiz System Technology and Code Explanation

> This document explains the technologies and source code of the Smart Lighting IoT / SmartBiz system. It is written for a beginner BSIT student presentation. It uses actual files and examples from this project.

## 1. Quick System Summary

SmartBiz is a Laravel-based smart lighting dashboard that connects an ESP32 device to a MySQL database. The system displays the LED state, motion events, energy estimates, settings, schedules, and AI prediction results.

The ESP32 sends data through protected API routes. Laravel saves the data using Eloquent models and migrations. The web dashboard displays it using Blade views, Tailwind CSS, HTML, and Chart.js/JavaScript.

A separate Python AI pipeline is available for synthetic demonstration predictions. It is not the part that directly turns the LED on or off.

---

# PART 1: Frontend (User Interface)

## 1.1 HTML

### What is HTML?

HTML means **HyperText Markup Language**. It creates the structure of a web page.

Simple example: HTML is like the skeleton of a house. It defines places for headings, forms, buttons, tables, and text. It does not decide the full appearance or logic by itself.

### Purpose in SmartBiz

HTML appears inside Blade files. It creates the dashboard cards, settings form, labels, tables, navigation, and buttons.

### Actual example

File: [resources/views/pages/settings.blade.php](resources/views/pages/settings.blade.php)

```html
<form method="POST" action="{{ route('settings.update') }}" class="grid grid-cols-1 gap-5 rounded-lg bg-slate-50 p-4 md:grid-cols-2 md:p-5 mb-6">
    @csrf

    <label for="electricity_rate">Electricity Rate</label>
    <input
        id="electricity_rate"
        name="electricity_rate"
        type="number"
        min="0.0001"
        max="999999"
        step="0.0001"
        value="{{ old('electricity_rate', number_format($electricityRate, 4, '.', '')) }}"
        required
        class="field-control settings-input-group-middle"
    >

    <button type="submit" class="app-button app-button-primary">
        Save Settings
    </button>
</form>
```

### Line-by-line explanation

- `<form method="POST">`: Creates a form that sends data to the server using POST.
- `action="{{ route('settings.update') }}"`: Blade creates the real URL for the Settings update route.
- `@csrf`: Adds Laravel's security token to prevent cross-site request forgery.
- `<label>`: Gives a readable name to the input field.
- `<input>`: Creates the electricity-rate text/number field.
- `id="electricity_rate"`: Connects the label to this input.
- `name="electricity_rate"`: The name Laravel receives in `Request::validate()`.
- `type="number"`: Makes the browser show a number input.
- `min`, `max`, and `step`: Set accepted number ranges and decimal precision.
- `value="{{ ... }}"`: Inserts the saved or previously entered electricity rate.
- `required`: Requires the user to enter a value.
- `<button type="submit">`: Sends the form when pressed.

---

## 1.2 CSS

### What is CSS?

CSS means **Cascading Style Sheets**. It controls the appearance of HTML elements.

Simple example: If HTML creates a chair, CSS chooses the chair's color, size, position, and spacing.

### Purpose in SmartBiz

SmartBiz uses CSS for:

- Sidebar and mobile navigation colors;
- Dashboard card borders and shadows;
- Form sizes and focus states;
- Responsive layouts;
- Dashboard and AI section spacing.

### Actual examples

File: [resources/css/app.css](resources/css/app.css)

```css
.app-button {
    @apply inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold leading-5 transition duration-150 ease-out;
}

.app-button-primary {
    @apply bg-blue-600 text-white shadow-sm hover:bg-blue-700 active:bg-blue-800;
}
```

```css
@media (min-width: 768px) {
    .lighting-control-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
```

### Line-by-line explanation

- `.app-button`: Defines reusable styling for buttons.
- `.app-button-primary`: Defines a blue primary-button style.
- `@apply`: Lets CSS use Tailwind CSS utility styles.
- `min-h-11`, `px-4`, `text-sm`: Tailwind utility settings for height, horizontal padding, and text size.
- `hover:bg-blue-700`: Changes the color when the mouse hovers over the button.
- `@media (min-width: 768px)`: Applies the rule only on screens 768 pixels wide or wider.
- `repeat(2, minmax(0, 1fr))`: Creates two equal-width columns on larger screens.

---

## 1.3 JavaScript

### What is JavaScript?

JavaScript makes web pages interactive and can update the page while the application is running.

Simple example: HTML is the button, CSS makes it blue, and JavaScript decides what happens when it is clicked or when data is received.

### Purpose in SmartBiz

The project uses JavaScript with Chart.js to convert dashboard database values into an energy chart.

### Actual example

File: [resources/js/app.js](resources/js/app.js)

```javascript
import Chart from 'chart.js/auto';

document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('energyChart');

    if (!canvas) return;

    const labels = JSON.parse(canvas.dataset.labels || '[]');
    const values = JSON.parse(canvas.dataset.values || '[]');
    const isDay = canvas.dataset.period === 'day';

    new Chart(canvas, {
        type: isDay ? 'bar' : 'line',
        data: {
            labels: labels,
            datasets: [{
                label: isDay ? 'Daily total (kWh)' : 'Estimated kWh',
                data: values,
            }]
        }
    });
});
```

### Line-by-line explanation

- `import Chart from 'chart.js/auto'`: Loads the Chart.js library.
- `DOMContentLoaded`: Waits until the page is ready before running the chart code.
- `getElementById('energyChart')`: Finds the chart canvas in the Blade view.
- `if (!canvas) return`: Stops the chart code if no chart exists on the current page.
- `JSON.parse(...)`: Converts Blade data from JSON text into JavaScript arrays.
- `canvas.dataset.labels`: Reads values stored on the HTML canvas using `data-labels`.
- `canvas.dataset.values`: Reads energy values stored using `data-values`.
- `canvas.dataset.period`: Reads the selected period: day, month, or year.
- `isDay ? 'bar' : 'line'`: Uses a bar chart for day view and a line chart otherwise.
- `new Chart(...)`: Creates and renders the Chart.js graph.

The JavaScript entry file is bundled by Vite. This is configured in [vite.config.js](vite.config.js).

### Where the data comes from

File: [resources/views/dashboard/index.blade.php](resources/views/dashboard/index.blade.php)

```html
<canvas
    id="energyChart"
    data-labels='@json($energyLabels)'
    data-values='@json($energyValues)'
    data-period='{{ $period }}'>
</canvas>
```

Blade sends server data into HTML attributes. JavaScript reads those attributes and draws the chart.

---

## 1.4 Tailwind CSS v4

### What is Tailwind CSS v4?

Tailwind CSS is a CSS framework that provides ready-made utility classes such as `flex`, `grid`, `text-sm`, `p-4`, and `bg-blue-600`.

The project specifically uses Tailwind CSS 4. The versions are declared in [package.json](package.json):

```json
"@tailwindcss/vite": "^4.0.0",
"tailwindcss": "^4.0.0",
"vite": "^7.0.7"
```

### Purpose in SmartBiz

Tailwind gives SmartBiz a responsive and consistent visual layout without writing a separate CSS class for every small detail.

### Actual examples

File: [resources/views/layouts/app.blade.php](resources/views/layouts/app.blade.php)

```html
<main class="min-h-screen p-4 pb-28 sm:p-5 sm:pb-28 lg:ml-64 lg:p-12">
```

File: [resources/views/pages/settings.blade.php](resources/views/pages/settings.blade.php)

```html
<form method="POST" class="grid grid-cols-1 gap-5 rounded-lg bg-slate-50 p-4 md:grid-cols-2">
```

### Line-by-line explanation

- `min-h-screen`: Makes the main area at least as tall as the browser screen.
- `p-4`: Adds padding of four Tailwind units.
- `pb-28`: Adds extra bottom padding.
- `sm:p-5`: Changes padding on small screens and above.
- `lg:ml-64`: Adds left margin on large screens to make room for the sidebar.
- `grid`: Uses CSS Grid layout.
- `grid-cols-1`: Starts with one column.
- `md:grid-cols-2`: Changes to two columns on medium screens and above.
- `rounded-lg`: Adds a large rounded corner style.
- `bg-slate-50`: Applies a very light gray background.

Tailwind is connected to Vite through [vite.config.js](vite.config.js):

```javascript
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
        }),
        tailwindcss(),
    ],
});
```

The Tailwind entry is loaded with:

```css
@import 'tailwindcss';
```

This appears at the top of [resources/css/app.css](resources/css/app.css).

---

## 1.5 Blade

### What is Blade?

Blade is Laravel's template engine. It allows PHP-style logic to be used inside HTML files.

Blade files are usually named with the `.blade.php` ending.

### Purpose in SmartBiz

Blade:

- Reuses the layout for multiple pages;
- Inserts database values into the page;
- Runs conditions such as `@if` and `@foreach`;
- Builds CSRF-protected forms;
- Creates routes using `route(...)`;
- Sends dashboard values to JavaScript.

### Actual layout example

File: [resources/views/layouts/app.blade.php](resources/views/layouts/app.blade.php)

```blade
<title>@yield('title', 'SmartLighting')</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])

@foreach($navigation as $item)
    <a href="{{ route($item['route']) }}">
        <span>{{ $item['label'] }}</span>
    </a>
@endforeach

@yield('content')
```

### Line-by-line explanation

- `@yield('title', 'SmartLighting')`: Shows a page title if the child page provides it.
- `@vite(...)`: Loads the compiled CSS and JavaScript files.
- `@foreach(...)`: Repeats the HTML once for every navigation item.
- `{{ route(...) }}`: Prints the correct Laravel URL.
- `{{ $item['label'] }}`: Prints the visible navigation name.
- `@yield('content')`: Places the child-page content into the layout.

### Actual child-view example

File: [resources/views/pages/settings.blade.php](resources/views/pages/settings.blade.php)

```blade
@extends('layouts.app')

@section('title', 'Settings')
@section('heading', 'System Settings')

@section('content')
    @if($device)
        <p>Device settings are available.</p>
    @else
        <p>No registered device is available.</p>
    @endif
@endsection
```

- `@extends`: Uses the main layout.
- `@section('title')`: Gives a title to the layout.
- `@section('heading')`: Gives a page heading.
- `@if($device)`: Shows the first part only when a device exists.
- `@else`: Runs when no device exists.
- `@endsection`: Ends the content section.

### HTML, CSS, JavaScript, and Blade relationship

```text
Blade view -> HTML structure + Blade logic
CSS/Tailwind -> Visual appearance
JavaScript -> Browser interaction and Chart.js chart
```

---

# PART 2: Backend (Server-Side)

## 2.1 PHP 8.4

PHP is the server-side programming language used to run Laravel and process requests.

The project was verified with:

```text
PHP 8.4.28 (CLI)
Zend Engine v4.4.28
```

The project package requirements declare PHP `^8.2`, while the verified runtime is PHP 8.4.28.

File: [composer.json](composer.json)

```json
"require": {
    "php": "^8.2",
    "laravel/framework": "^12.0"
}
```

Actual PHP code appears in controllers, models, routes, jobs, services, and migrations.

Example from [app/Http/Controllers/DashboardController.php](app/Http/Controllers/DashboardController.php):

```php
public function controlLight(Request $request)
{
    $validated = $request->validate([
        'state' => ['required', 'in:ON,OFF'],
    ]);

    $device = Device::firstOrFail();

    DeviceCommand::create([
        'device_id' => $device->id,
        'requested_by' => auth()->id(),
        'command' => $validated['state'] === 'ON'
            ? 'LIGHT_ON'
            : 'LIGHT_OFF',
        'status' => 'pending',
        'issued_at' => now(),
    ]);
}
```

- `public function`: Creates an accessible PHP method.
- `$request`: Represents the incoming browser/device request.
- `validate(...)`: Checks and filters submitted data.
- `Device::firstOrFail()`: Gets the first device or stops with an error if none exists.
- `DeviceCommand::create(...)`: Creates a database command through Eloquent.
- `auth()->id()`: Gets the ID of the logged-in user.
- `now()`: Gets the current server time.

## 2.2 Laravel 12

Laravel is a PHP web application framework. It provides routing, validation, database tools, authentication, queues, and Blade templates.

The installed Laravel framework was verified as **Laravel 12.73.0**.

Laravel features used in SmartBiz include:

- Routes;
- Middleware;
- Controllers;
- Blade templates;
- Eloquent ORM;
- Database migrations;
- Queue jobs;
- Laravel Process for running Python;
- Sanctum authentication for API routes.

Why Laravel is useful:

- It organizes code into clear folders;
- It provides secure request validation;
- It gives a familiar database API;
- It manages web and API routing;
- It can queue the AI prediction job.

## 2.3 Object-Oriented Programming (OOP)

OOP means organizing code into classes and objects. A class is a design or template, while an object is a usable instance of that template.

| OOP concept | Meaning | Actual evidence in SmartBiz |
|---|---|---|
| Class | Blueprint containing properties and methods | `Device`, `DeviceController`, `RunAiPrediction`, `PythonPredictionService` |
| Object | Instance created from a class | Models retrieved or created by Eloquent, such as `Device::firstOrFail()` |
| Encapsulation | Keeping data and behavior inside objects and exposing controlled access | Models use protected `$fillable`, protected `$casts`, and public relationship methods |
| Inheritance | One class receives behavior from a parent class | `Device extends Model`, `DeviceController extends Controller`, `RunAiPrediction implements ShouldQueue` |
| Polymorphism | Related objects can respond through common or overridden behavior | Limited direct evidence exists through Laravel base classes and overrides such as `getRouteKeyName()` |
| Abstraction | Hiding implementation details behind simpler definitions | `PythonPredictionService::predict()` hides the Python process and JSON parsing; Laravel base abstractions are inherited |

### 1. Class

Actual class examples:

File: [app/Models/Device.php](app/Models/Device.php)

```php
class Device extends Model
{
    protected $fillable = [
        'device_name',
        'device_code',
        'is_online',
        'last_seen_at',
        'firmware_version',
        'bulb_wattage',
    ];
}
```

The `Device` class is the PHP definition for devices and their database relationships.

Actual class example for AI:

File: [app/Services/PythonPredictionService.php](app/Services/PythonPredictionService.php)

```php
class PythonPredictionService
{
    public function predict(array $features): array
    {
        // Runs the Python script and returns prediction data.
    }
}
```

### 2. Object

Eloquent returns an object that represents one database row.

Example from [app/Http/Controllers/DashboardController.php](app/Http/Controllers/DashboardController.php):

```php
$device = Device::firstOrFail();
```

Here `$device` is an object representing a device row. Its properties and relationships can be accessed, for example:

```php
$device->deviceSetting;
$device->motionEvents;
```

`Device::create(...)` is another way the application creates a model object and saves it to the database.

### 3. Encapsulation

Encapsulation means that a class controls how its data is stored and described.

File: [app/Models/MotionEvent.php](app/Models/MotionEvent.php)

```php
protected $fillable = [
    'device_id',
    'motion_detected',
    'detected_at',
    'data_origin',
];

protected function casts(): array
{
    return [
        'motion_detected' => 'boolean',
        'detected_at' => 'datetime',
    ];
}
```

- `$fillable` limits which fields may be mass-assigned.
- `casts()` tells Eloquent how to convert and present values.
- `motion_detected` is converted to `true` or `false`.
- `detected_at` is converted to a date/time object.

Another encapsulation example is the private data validation rules and helper methods inside [app/Http/Controllers/Api/DeviceController.php](app/Http/Controllers/Api/DeviceController.php):

```php
private const EVENT_METADATA_RULES = [
    'event_uuid' => 'sometimes|required_with:episode_id,device_session_id,event_sequence|uuid',
    'episode_id' => 'sometimes|nullable|uuid',
];
```

### 4. Inheritance

Inheritance means a child class receives behavior from a parent class.

Examples:

```php
class Device extends Model
```

File: [app/Models/Device.php](app/Models/Device.php)

`Device` inherits Eloquent model behavior such as `create()`, `where()`, `save()`, and `firstOrFail()`.

```php
class DashboardController extends Controller
```

File: [app/Http/Controllers/DashboardController.php](app/Http/Controllers/DashboardController.php)

The controller inherits Laravel's base controller behavior and conventions.

```php
class RunAiPrediction implements ShouldQueue
```

File: [app/Jobs/RunAiPrediction.php](app/Jobs/RunAiPrediction.php)

The job uses Laravel's queue contract and traits to become a queue job.

```php
class AiPredictionException extends RuntimeException
```

File: [app/Exceptions/AiPredictionException.php](app/Exceptions/AiPredictionException.php)

The custom exception inherits from PHP's `RuntimeException`.

### 5. Polymorphism

Polymorphism means different classes or behaviors can be accessed through a common interface or parent contract.

There is some code-level evidence of polymorphic behavior through Laravel inheritance and method contracts:

File: [app/Models/AiPrediction.php](app/Models/AiPrediction.php)

```php
public function getRouteKeyName(): string
{
    return 'uuid';
}
```

This method changes the route-key behavior for `AiPrediction` so Laravel uses `uuid` instead of the normal numeric `id`.

A custom exception overriding/using the `RuntimeException` constructor is also visible:

```php
public function __construct(
    public readonly string $errorCode,
    string $message,
) {
    parent::__construct($message);
}
```

This is a real example of a child behavior built on a parent exception type.

Do not claim a large polymorphism design is used throughout the project. It is present only in limited Laravel and PHP inheritance patterns. The project does not clearly show an interface with several unrelated implementations.

### 6. Abstraction

Abstraction hides complex steps behind a smaller, easier method.

File: [app/Services/PythonPredictionService.php](app/Services/PythonPredictionService.php)

```php
$result = $service->predict($prediction->input_features);
```

The job calls `predict()` and does not need to know every Python command detail.

Inside `PythonPredictionService`, `predict()` hides:

- Checking the Python executable and files;
- Building the process command;
- Running Python;
- Parsing JSON;
- Checking labels and probabilities;
- Returning a clean array to Laravel.

This is a clear abstraction boundary.

The project also uses abstract/base framework classes such as [app/Http/Controllers/Controller.php](app/Http/Controllers/Controller.php):

```php
abstract class Controller
{
    // Shared controller base.
}
```

It is an abstract base class, even though this specific file currently has no abstract methods.

## 2.4 MVC Architecture

MVC means **Model-View-Controller**.

| MVC part | Role | SmartBiz example |
|---|---|---|
| Model | Represents and manages database data | `Device`, `MotionEvent`, `EnergyRecord`, `AiPrediction` |
| View | Displays the interface | Blade files in `resources/views/` |
| Controller | Receives requests and coordinates work | `DashboardController`, `DeviceController`, `AiPredictionController` |

### Actual MVC flow

Example route:

File: [routes/web.php](routes/web.php)

```php
Route::get('/settings', [DashboardController::class, 'settings'])
    ->name('settings');
```

Flow:

1. The browser requests `/settings`.
2. Laravel finds the `settings` route.
3. The route calls `DashboardController::settings()`.
4. The controller gets data through Eloquent models.
5. Laravel returns the Blade settings view.

Another example:

```php
Route::post('/controls/light', [DashboardController::class, 'controlLight'])
    ->name('controls.light');
```

The browser sends ON or OFF. The controller validates it and creates a `DeviceCommand` for the ESP32.

### Models

Models represent database entities and relationships.

Examples:

- [app/Models/Device.php](app/Models/Device.php): Device information and relationships;
- [app/Models/MotionEvent.php](app/Models/MotionEvent.php): Motion sensor events;
- [app/Models/RelayEvent.php](app/Models/RelayEvent.php): LED relay state changes;
- [app/Models/DeviceSetting.php](app/Models/DeviceSetting.php): Operating mode, timeout, electricity rate, and schedule;
- [app/Models/DeviceCommand.php](app/Models/DeviceCommand.php): Pending ON/OFF commands;
- [app/Models/EnergyRecord.php](app/Models/EnergyRecord.php): Estimated energy and cost records;
- [app/Models/AiPrediction.php](app/Models/AiPrediction.php): AI prediction status, input, label, and probabilities;
- [app/Models/LightingEpisode.php](app/Models/LightingEpisode.php): Grouped lighting activity episode.

Example relationship:

```php
public function deviceSetting(): HasOne
{
    return $this->hasOne(DeviceSetting::class);
}

public function energyRecords(): HasMany
{
    return $this->hasMany(EnergyRecord::class);
}
```

- `HasOne`: One device has one setting record.
- `HasMany`: One device can have many energy records.

### Controllers

Controllers handle requests and coordinate models and views.

`DashboardController`:

- Loads dashboard status;
- Queries recent motion and relay events;
- Calculates estimated energy and cost;
- Returns Blade pages;
- Queues ON/OFF commands;
- Updates mode and schedule settings.

`DeviceController`:

- Handles ESP32 heartbeat requests;
- Saves motion events;
- Saves relay events;
- Provides device commands and settings;
- Records acknowledgements.

`AiPredictionController`:

- Validates AI input;
- Checks demo mode;
- Prevents duplicate request keys;
- Creates an AI prediction record;
- Dispatches `RunAiPrediction`.

### Jobs

A Job performs work that can be queued.

File: [app/Jobs/RunAiPrediction.php](app/Jobs/RunAiPrediction.php)

```php
class RunAiPrediction implements ShouldQueue
{
    public function handle(PythonPredictionService $service): void
    {
        $prediction = AiPrediction::find($this->predictionId);

        $prediction->update([
            'status' => 'running',
        ]);

        $result = $service->predict($prediction->input_features);

        $prediction->update([
            'status' => 'completed',
            'predicted_label' => $result['predicted_label'],
            'probabilities' => $result['probabilities'],
        ]);
    }
}
```

Simple explanation:

- The job receives the prediction record ID.
- It marks the record as running.
- It asks `PythonPredictionService` for a result.
- It saves the completed label and probabilities.
- If Python fails, it saves a failed status and error code.

---

# PART 3: Database

## 3.1 MySQL 8

MySQL is a relational database management system. It stores data in tables, columns, and rows.

The project `.env` is configured with:

- `DB_CONNECTION=mysql`
- `DB_PORT=3306`
- `DB_DATABASE=smart_lighting_iot`

The database configuration is in [config/database.php](config/database.php).

The project database backup is MySQL dump 8.0.44 and reports server version 8.0.44. File: [backups/smart_lighting_iot_backup_2026-12-11.sql](../backups/smart_lighting_iot_backup_2026-12-11.sql)

Credentials and passwords are intentionally not included in this document.

## 3.2 SQL

SQL means **Structured Query Language**. It is used to define tables and manage records.

Examples from migrations include:

```php
Schema::create('motion_events', function (Blueprint $table) {
    $table->id();
    $table->foreignId('device_id')
        ->constrained()
        ->cascadeOnDelete();
    $table->boolean('motion_detected')->default(true);
    $table->timestamp('detected_at')->index();
});
```

This migration creates the `motion_events` table.

- `id()`: Adds an auto-incrementing primary key.
- `foreignId('device_id')`: Adds a foreign key referring to `devices`.
- `constrained()`: Automatically connects it to the `devices` table.
- `cascadeOnDelete()`: Deletes the motion events if their device is deleted.
- `boolean(...)`: Stores true/false motion status.
- `timestamp(...)`: Stores a date and time.
- `index()`: Makes searches by detected time faster.

### SQL does more than migration

Eloquent internally converts PHP methods into SQL.

For example:

```php
Device::with('deviceSetting')->first();
```

Conceptually, this asks for the first device and loads its one setting. Laravel/Eloquent builds the SQL queries and creates model objects.

## 3.3 Laravel Eloquent ORM

Eloquent ORM is Laravel's object-to-database mapping tool.

ORM means **Object-Relational Mapping**: a database row is represented as a PHP object, so developers can use methods instead of writing raw SQL for common operations.

### Device information

Model: [app/Models/Device.php](app/Models/Device.php)

Migration: [database/migrations/2026_11_22_031310_create_devices_table.php](database/migrations/2026_11_22_031310_create_devices_table.php)

Stored fields include:

- Device name;
- Unique device code;
- Token hash;
- Online status;
- Last seen time;
- Firmware version;
- Bulb wattage.

Actual operation:

```php
$device = $request->attributes->get('device');

$device->is_online = true;
$device->last_seen_at = now();
$device->save();
```

This updates the same device object and saves the fields back to MySQL.

### Motion events

Model: [app/Models/MotionEvent.php](app/Models/MotionEvent.php)

Migration: [database/migrations/2026_11_22_031311_create_motion_events_table.php](database/migrations/2026_11_22_031311_create_motion_events_table.php)

Controller example:

```php
$event = MotionEvent::create([
    'device_id' => $device->id,
    'motion_detected' => $data['motion_detected'],
    'detected_at' => now(),
    'data_origin' => 'esp32',
]);
```

This inserts one motion event and connects it to a device through `device_id`.

### Lighting events / relay events

Model: [app/Models/RelayEvent.php](app/Models/RelayEvent.php)

Migration: [database/migrations/2026_11_22_031312_create_relay_events_table.php](database/migrations/2026_11_22_031312_create_relay_events_table.php)

Stored fields include:

- Device ID;
- Whether the relay is ON;
- Change source: automatic, manual, or schedule;
- Time changed.

Controller example:

```php
RelayEvent::create([
    'device_id' => $device->id,
    'is_on' => $isOn,
    'source' => $data['source'] ?? 'automatic',
    'changed_at' => now(),
]);
```

### Lighting episodes

Migration: [database/migrations/2026_12_10_151500_create_lighting_episodes_table.php](database/migrations/2026_12_10_151500_create_lighting_episodes_table.php)

A lighting episode groups motion and relay activity for AI dataset preparation. The table uses a UUID primary key and a foreign key to `devices`.

The project also has [app/Models/LightingEpisode.php](app/Models/LightingEpisode.php).

### Commands

Migration: [database/migrations/2026_11_22_031312_create_device_commands_table.php](database/migrations/2026_11_22_031312_create_device_commands_table.php)

Model: [app/Models/DeviceCommand.php](app/Models/DeviceCommand.php)

Example:

```php
DeviceCommand::create([
    'device_id' => $device->id,
    'requested_by' => auth()->id(),
    'command' => 'LIGHT_ON',
    'status' => 'pending',
    'issued_at' => now(),
]);
```

The ESP32 can retrieve pending commands through `/api/device/commands`.

### Settings

Migration: [database/migrations/2026_11_22_031313_create_device_settings_table.php](database/migrations/2026_11_22_031313_create_device_settings_table.php)

Model: [app/Models/DeviceSetting.php](app/Models/DeviceSetting.php)

Example:

```php
DeviceSetting::updateOrCreate(
    ['device_id' => $device->id],
    ['operating_mode' => $validated['operating_mode']]
);
```

- `updateOrCreate`: Updates the setting if it exists.
- It creates the setting if it does not exist yet.
- `device_id` identifies the device record.

The settings migration also enforces one settings row per device using `unique()`.

### Energy records

Migration: [database/migrations/2026_11_22_031315_create_energy_records_table.php](database/migrations/2026_11_22_031315_create_energy_records_table.php)

Model: [app/Models/EnergyRecord.php](app/Models/EnergyRecord.php)

Each record contains:

- Device ID;
- Record date;
- Relay ON seconds;
- Estimated energy in kWh;
- Estimated cost.

Actual controller operation:

```php
$periodQuery = EnergyRecord::where('device_id', $device->id)
    ->orderBy('record_date');

$periodRecords = $periodQuery
    ->whereDate('record_date', (string) $periodValue)
    ->get();
```

This retrieves energy records for the selected day.

### AI records

Migration: [database/migrations/2026_12_11_000000_create_ai_predictions_table.php](database/migrations/2026_12_11_000000_create_ai_predictions_table.php)

Model: [app/Models/AiPrediction.php](app/Models/AiPrediction.php)

Stored fields include:

- UUID and request key;
- Optional device and lighting episode IDs;
- Model version and scope;
- Data origin;
- Status;
- Input features;
- Predicted label;
- Probabilities;
- Warning and error fields;
- Request and completion times.

## 3.4 Database migrations

A migration is a PHP file that describes database table creation or modification.

Advantages:

- Team members can reproduce the database structure;
- Schema changes are tracked through files;
- Laravel can create or remove tables consistently;
- Foreign keys and indexes are clearly visible.

Actual migration relationships:

| Child table | Relationship | Effect |
|---|---|---|
| `motion_events.device_id` | Many motion events belong to one device | `cascadeOnDelete` |
| `relay_events.device_id` | Many relay events belong to one device | `cascadeOnDelete` |
| `device_settings.device_id` | One setting row belongs to one device | Unique and `cascadeOnDelete` |
| `device_commands.device_id` | Many commands belong to one device | `cascadeOnDelete` |
| `energy_records.device_id` | Many records belong to one device | `cascadeOnDelete` |
| `device_commands.requested_by` | Optional command requester | User foreign key with `nullOnDelete` |

## 3.5 Database relationships in models

In [app/Models/Device.php](app/Models/Device.php):

- `motionEvents()`: one-to-many;
- `deviceCommands()`: one-to-many;
- `relayEvents()`: one-to-many;
- `lightingEpisodes()`: one-to-many;
- `deviceSetting()`: one-to-one;
- `energyRecords()`: one-to-many.

Related models use `BelongsTo` for the inverse side.

Example:

```php
public function device(): BelongsTo
{
    return $this->belongsTo(Device::class);
}
```

This means a motion event belongs to a device.

---

# PART 4: AI Component

## 4.1 Python

Python is the programming language used for:

- Preparing datasets;
- Generating synthetic records;
- Training the model;
- Evaluating the model;
- Running predictions.

The Python AI files are located in [ai/src/](ai/src/).

The Python dependencies are declared in [ai/requirements.txt](ai/requirements.txt):

- pandas;
- scikit-learn;
- joblib.

## 4.2 Scikit-learn

Scikit-learn is a Python machine-learning library.

Actual code in [ai/src/train_model.py](ai/src/train_model.py):

```python
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import RandomForestClassifier
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder
```

The project uses scikit-learn for:

- Preprocessing numeric and categorical features;
- Building a pipeline;
- Training a Random Forest;
- Calculating metrics;
- Generating a confusion matrix.

## 4.3 Random Forest Classifier

Random Forest is a machine-learning algorithm that combines many decision trees and takes a combined result from them.

Simple example: Imagine 300 students answering the same classification question. The system combines their answers. One unusual answer has less influence because many trees contribute to the final result.

Actual code:

```python
classifier = RandomForestClassifier(
    n_estimators=300,
    random_state=42,
    class_weight=class_weight,
)
```

- `n_estimators=300`: Uses 300 decision trees.
- `random_state=42`: Makes training reproducible with the same settings.
- `class_weight`: Can balance classes if class distribution is significantly uneven.

The model's output classes are:

- `Efficient`;
- `Moderate`;
- `Potentially Wasteful`.

These labels are represented by the actual code in [ai/src/generate_synthetic_dataset.py](ai/src/generate_synthetic_dataset.py):

```python
LABELS = ["Efficient", "Moderate", "Potentially Wasteful"]
```

## 4.4 The six input features

The prediction script uses exactly six input features:

1. `duration_seconds`;
2. `motion_report_count_observed`;
3. `motion_true_event_count_observed`;
4. `motion_false_event_count_observed`;
5. `seconds_to_first_true_motion`;
6. `relay_source`.

They are declared in [ai/src/predict.py](ai/src/predict.py):

```python
FEATURES = [
    "duration_seconds",
    "motion_report_count_observed",
    "motion_true_event_count_observed",
    "motion_false_event_count_observed",
    "seconds_to_first_true_motion",
    "relay_source",
]
```

The first five are numeric. `relay_source` is categorical and is converted using one-hot encoding during training.

## 4.5 Joblib

Joblib is used to save and load the trained model file.

Actual training code:

```python
joblib.dump(
    {
        "pipeline": model,
        "features": FEATURES,
        "model_version": MODEL_VERSION,
    },
    output_dir / "models" / "lighting-activity-rf-v1.joblib",
)
```

The model is saved as:

[ai/synthetic_output/models/lighting-activity-rf-v1.joblib](ai/synthetic_output/models/lighting-activity-rf-v1.joblib)

Prediction code loads it:

```python
artifact = joblib.load(model_path)
model = artifact["pipeline"]
```

Joblib is therefore used for model serialization and deserialization.

## 4.6 Dataset preparation

[ai/src/prepare_dataset.py](ai/src/prepare_dataset.py) prepares trusted real ESP32/light episode data.

It:

- Reads an exported CSV;
- Requires specific columns;
- Includes only rows marked `eligible`;
- Includes only recognized activity labels;
- Does not generate labels;
- Rejects synthetic records;
- Writes the output to `ai/data/real_episodes.csv`.

Actual report: [ai/reports/dataset_preparation_report.json](ai/reports/dataset_preparation_report.json)

Verified report values:

- Source row count: `0`;
- Prepared row count: `0`;
- Eligible episode count: `0`;
- Preparation status: `no_eligible_records`.

The report's source summary notes that 111 episode candidates were unknown and 119 unknown export rows were separate.

Therefore, the project does not currently have a real-data-trained model.

## 4.7 Synthetic dataset generation

[ai/src/generate_synthetic_dataset.py](ai/src/generate_synthetic_dataset.py) creates a synthetic test dataset.

Actual reported result: [ai/reports/synthetic_dataset_report.json](ai/reports/synthetic_dataset_report.json)

Verified values:

- Dataset type: synthetic;
- Total records: 300;
- 100 Efficient records;
- 100 Moderate records;
- 100 Potentially Wasteful records;
- Random seed: 42;
- Purpose: testing the training/evaluation pipeline.

The generator creates label ranges according to simulated unused motion seconds:

```python
if label == "Efficient":
    unused_seconds = rng.randint(5, 60)
elif label == "Moderate":
    unused_seconds = rng.randint(61, 180)
else:
    unused_seconds = rng.randint(181, 600)
```

These are simplified synthetic assumptions, not confirmed real user behavior or real sensor ground truth.

## 4.8 Model training

[ai/src/train_model.py](ai/src/train_model.py) sorts eligible records chronologically, then uses an 80/20 split:

```python
ordered = sorted(eligible, key=lambda row: row["ended_at"])
split_at = int(len(ordered) * 0.8)
training_rows = ordered[:split_at]
testing_rows = ordered[split_at:]
```

For 300 synthetic records:

- 240 training records;
- 60 testing records.

The project trains a pipeline containing:

- Numeric median imputation;
- Categorical most-frequent imputation;
- One-hot encoding;
- A 300-tree Random Forest classifier.

It saves the trained pipeline for prediction.

## 4.9 Synthetic model performance

Actual report: [ai/synthetic_output/reports/evaluation_report.json](ai/synthetic_output/reports/evaluation_report.json)

Verified synthetic test metrics:

| Metric | Reported result |
|---|---:|
| Accuracy | 68.33% |
| Macro precision | 70.21% |
| Macro recall | 68.33% |
| Macro F1 | 68.59% |

The independent synthetic evaluation report is [ai/synthetic_output/reports/independent_evaluation_report.json](ai/synthetic_output/reports/independent_evaluation_report.json).

Important presentation caveat:

- The performance is based only on synthetic test data;
- It does not prove real-world accuracy;
- It does not prove actual electricity savings;
- No real ESP32 training records were used.

## 4.10 Model prediction

[ai/src/predict.py](ai/src/predict.py) loads the `.joblib` model and creates a JSON result.

```python
frame = pd.DataFrame([
    {key: values[key] for key in expected_features}
])

prediction = model.predict(frame)[0]
raw = model.predict_proba(frame)[0]
```

- `model.predict()` chooses one output class.
- `model.predict_proba()` estimates probability for each class.

It prints JSON to standard output so Laravel can receive it.

## 4.11 How Laravel communicates with Python

The communication path is:

```text
Browser/API
    -> AiPredictionController
    -> AiPrediction database record
    -> RunAiPrediction queue job
    -> PythonPredictionService
    -> Python predict.py process
    -> .joblib Random Forest model
    -> JSON response
    -> Laravel saves prediction in MySQL
    -> Dashboard/AI API displays it
```

Actual Laravel service code:

File: [app/Services/PythonPredictionService.php](app/Services/PythonPredictionService.php)

```php
$command = [
    $pythonPath,
    $scriptPath,
    '--model',
    $modelPath,
    '--duration',
    (string) $features['duration_seconds'],
    '--relay-source',
    (string) $features['relay_source'],
];

$result = Process::timeout(max(1, $timeout))->run($command);
$output = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
```

- Laravel builds a command with the Python executable.
- Laravel passes the six inputs as command arguments.
- Python executes `predict.py`.
- Python prints JSON.
- Laravel decodes the JSON.
- Laravel validates the label and probabilities.

## 4.12 Does AI directly control the LED?

**No.** The project evidence does not show the AI changing relay or LED state directly.

The AI result is stored in `ai_predictions`. The actual LED control path is through:

- [routes/web.php](routes/web.php): `POST /controls/light`;
- [app/Http/Controllers/DashboardController.php](app/Http/Controllers/DashboardController.php): `controlLight()`;
- [app/Models/DeviceCommand.php](app/Models/DeviceCommand.php): stores `LIGHT_ON` or `LIGHT_OFF`;
- [routes/api.php](routes/api.php): ESP32 retrieves commands through `/api/device/commands`.

This is separate from `AiPredictionController` and `RunAiPrediction`.

In simple terms: AI gives an informational category and probabilities; the LED remains controlled through explicit manual, schedule, or device logic.

---

# PART 5: Quick Questions for System Defense

## 1. What is your frontend?

**Answer:** Our frontend is the web interface built with HTML, Blade, CSS, Tailwind CSS, JavaScript, and Chart.js.

**Simple explanation:** It is what the user sees in the dashboard, settings, and history pages.

## 2. What is your frontend framework?

**Answer:** We use Tailwind CSS v4 for styling and Laravel Blade for views/templates. Laravel/Vite manages frontend assets.

Blade is a template engine, while Tailwind is a CSS framework. They solve different frontend jobs.

## 3. What is your backend?

**Answer:** The backend is Laravel 12 running on PHP 8.4.28.

## 4. What programming language is used in your backend?

**Answer:** PHP 8.4.

## 5. What is OOP?

**Answer:** OOP is Object-Oriented Programming. It organizes code into classes and objects.

**Taglish:** OOP means gumagawa tayo ng code sa klase na may data at methods, para maayos at ma-reuse.

## 6. Where can we see OOP in your system?

**Answer:** In the models, controllers, jobs, services, exceptions, and migrations.

Examples:

- `Device extends Model`;
- `DashboardController extends Controller`;
- `RunAiPrediction` implements Laravel queue behavior;
- `PythonPredictionService` encapsulates Python execution.

## 7. What is MVC?

**Answer:** MVC is Model-View-Controller.

- Model handles data;
- View displays interface;
- Controller handles requests and coordinates actions.

## 8. What is the difference between Model, View, and Controller?

**Answer:**

| Part | Main responsibility |
|---|---|
| Model | Database structure and relationships |
| View | HTML and Blade interface |
| Controller | Incoming request logic and coordination |

## 9. What database do you use?

**Answer:** MySQL 8. The project backup reports MySQL 8.0.44, and `.env` selects the `mysql` connection on port 3306.

## 10. What is SQL?

**Answer:** SQL is used to create tables and insert, update, retrieve, or delete database records.

In SmartBiz, migrations define SQL database structure, while Eloquent usually creates SQL operations through PHP methods.

## 11. What is Laravel Eloquent?

**Answer:** Eloquent is Laravel's ORM. It lets PHP code treat database rows as model objects.

Example:

```php
Device::firstOrFail();
```

## 12. What is your AI programming language?

**Answer:** Python.

## 13. What algorithm does your AI use?

**Answer:** A Random Forest Classifier using 300 decision trees.

## 14. How does your AI communicate with Laravel?

**Answer:** Laravel sends six feature values to `predict.py` through a process command. Python loads the Joblib model and prints JSON. Laravel decodes and validates it, then saves the result to MySQL.

## 15. Does the AI directly control the LED?

**Answer:** No. AI predictions are informational and synthetic-demo based. LED ON/OFF commands are handled separately by Laravel and the ESP32 command flow.

## 16. Why did you use Laravel?

**Answer:** Laravel provides organized MVC structure, secure validation, Blade templates, routing, Eloquent ORM, migrations, authentication, queues, and process execution in one framework.

## 17. Why did you use MySQL?

**Answer:** The project needs structured, relational data for devices, events, commands, settings, energy records, episodes, and AI predictions. MySQL provides relational tables and foreign-key connections.

## 18. Why did you use Random Forest?

**Answer:** Random Forest combines many decision trees. It can handle mixed numeric and categorical features and output both a category and class probabilities. It is useful for testing the SmartBiz AI pipeline.

## 19. How many AI input features are used?

**Answer:** Six:

- Duration;
- Motion report count;
- True motion count;
- False motion count;
- Seconds to first true motion;
- Relay source.

## 20. What are the AI output classes?

**Answer:** Efficient, Moderate, and Potentially Wasteful.

## 21. How many records are in the synthetic dataset?

**Answer:** 300: 100 of each of the three classes.

## 22. How is the synthetic dataset split?

**Answer:** 240 records for training and 60 records for chronological testing.

## 23. What is the synthetic model accuracy?

**Answer:** The report shows 68.33% accuracy on the synthetic test set.

**Defense reminder:** Add that this value is not real-world accuracy because real ESP32 records were not used.

## 24. How many real episodes are prepared for training?

**Answer:** Zero eligible episodes.

## 25. How does the system identify duplicate motion or relay events?

**Answer:** `DeviceController` uses event UUID, device session ID, event sequence, and database transactions to detect duplicates and conflicting payloads.

## 26. What is the difference between a migration and Eloquent?

**Answer:** A migration defines or changes database structure. Eloquent provides PHP objects and methods for reading and writing records.

## 27. What is Tailwind CSS v4?

**Answer:** It is a utility-first CSS framework. The project uses its Vite plugin and utility classes for layout and styling.

## 28. What is Blade used for?

**Answer:** Blade combines HTML with Laravel logic. It supports layouts, conditions, loops, route URLs, and server-provided values.

## 29. What is a Laravel Job?

**Answer:** A Job is a unit of work that Laravel can run through a queue. SmartBiz uses `RunAiPrediction` to update an AI prediction asynchronously.

## 30. What is JSON in your AI communication?

**Answer:** JSON is a text format used to exchange structured data. Python outputs prediction JSON, and Laravel parses it into a PHP array.

## 31. Why are the AI results synthetic demo results?

**Answer:** The real prepared dataset has zero eligible episodes, while the synthetic dataset was created only to test and demonstrate the AI pipeline.

## 32. What happens if Python fails?

**Answer:** `RunAiPrediction` catches errors and updates the prediction record with a failed status and an error code or message.

## 33. What happens if a user sends the same AI request key twice?

**Answer:** `AiPredictionController` checks the existing request key and input values. Matching duplicates return the existing prediction; conflicting values return an HTTP 409 request-payload conflict.

## 34. Why can a teacher challenge the AI accuracy claim?

**Answer:** The reported accuracy comes from synthetic data, and real-device data may behave differently. The system has not produced real-world validated accuracy.

---

# PART 6: Simple System Explanation

## Short defense script - English

> SmartBiz is a Laravel 12 smart lighting web system developed with PHP 8.4 and MySQL 8. It allows users to view device status, motion activity, relay activity, energy estimates, settings, schedules, and AI prediction results. The frontend is built with Blade, HTML, Tailwind CSS v4, JavaScript, and Chart.js. Laravel routes requests to controllers, which use Eloquent models to retrieve or save data in MySQL. The ESP32 sends motion and relay events through API routes. The system also uses a separate Python AI pipeline with a Random Forest model containing 300 decision trees. It uses six features and returns Efficient, Moderate, or Potentially Wasteful. The current model is trained and tested only on 300 synthetic records, so its synthetic accuracy of 68.33% is for pipeline demonstration and is not claimed as real-world accuracy. Real eligible episodes are currently zero. The AI prediction is informational and does not directly turn the LED on or off.

## Short defense script - Taglish

> SmartBiz is a Laravel 12 smart lighting system na ginagamit namin with PHP 8.4 and MySQL 8. Sa dashboard, pwede makita ang status ng device, motion events, relay or LED status, energy estimate, settings, at AI prediction. Blade ang ginagamit para sa page structure at Laravel templates; Tailwind CSS ang styling, JavaScript at Chart.js ang gumagawa ng chart. Ang Laravel controller ang nagpro-process ng request, tapos ang Eloquent models ang nag-save at nagkuha ng data sa MySQL. Ang ESP32 ang nagpapadala ng motion at relay events sa API. May separate Python AI pipeline na Random Forest, may 300 decision trees, at may six input features. Ang output ay Efficient, Moderate, o Potentially Wasteful. But synthetic data lang ang ginamit sa training at testing ngayon, kaya 68.33% ang synthetic accuracy at hindi ibig sabihin guaranteed na accurate sa totoong ESP32. Wala pang eligible real episodes, kaya zero ang real prepared dataset. Hindi rin direktang kino-control ng AI ang LED; separate ang ON/OFF command flow.

## 30-second answer

> SmartBiz is a web-based smart lighting system. Laravel 12 is the backend and MySQL stores device and sensor data. Blade and Tailwind form the interface, JavaScript and Chart.js display the energy chart, and the ESP32 communicates through API routes. A Python Random Forest model provides informational synthetic-demo predictions using six features. It is not directly controlling the LED and is not validated on real sensor data yet.

---

# Suggested Source Inspection Checklist

The documentation is based on the following source areas:

- `composer.json` and `package.json`;
- `config/database.php` and `.env` connection settings;
- `routes/web.php` and `routes/api.php`;
- `app/Models/`;
- `app/Http/Controllers/`;
- `app/Jobs/RunAiPrediction.php`;
- `app/Services/PythonPredictionService.php`;
- `database/migrations/`;
- `resources/views/layouts/app.blade.php`;
- `resources/views/pages/settings.blade.php`;
- `resources/views/dashboard/index.blade.php`;
- `resources/css/app.css`;
- `resources/js/app.js`;
- `vite.config.js`;
- `ai/src/`;
- `ai/requirements.txt`;
- `ai/reports/`;
- `ai/synthetic_output/reports/`;
- MySQL backup header.

## Items that need further verification before the defense

1. **Live MySQL data**: The backup confirms server version 8.0.44 and database name, but live runtime table contents may change.
2. **ESP32 firmware**: The Laravel project does not include ESP32 firmware source or complete delivery audit records.
3. **Physical LED control implementation**: Laravel command generation is verified, but actual ESP32 firmware handling needs separate code or hardware demonstration.
4. **Real AI accuracy**: No real eligible episodes currently exist, so real-world accuracy is not available.
5. **Queue worker status**: The code dispatches a queue job, but a live test would verify that queue workers are running in the presentation environment.
6. **Python environment on the presentation computer**: The configured path and model file must exist on the computer used for the presentation.
7. **Live MySQL credentials**: Never state or display `.env` usernames/passwords. Only state the database name and engine if needed.

## Important technical questions to prepare

- Why is the AI result informational and not direct control?
- Why is a 68.33% synthetic score not called real-world accuracy?
- What is the difference between a synthetic dataset and real ESP32 data?
- How are motion/relay duplicates prevented?
- Why can a 300-record dataset be limited for real-world learning?
- How does Laravel pass a prediction task to Python?
- What is the difference between a Job, a Controller, and a Service?
- What database relationships exist and why are foreign keys used?
- How does Blade differ from JavaScript?
- What is the role of Tailwind CSS compared with custom CSS?
- What is OOP inheritance in this project?
- Which OOP principles are fully evidenced, and which are not claimed strongly?
