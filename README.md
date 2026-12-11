# SmartBiz

## IoT-Based Smart Lighting and Motion Monitoring System

SmartBiz is a web-based smart lighting prototype built with Laravel and MySQL. It receives data from an ESP32, monitors PIR motion events and relay/LED status, and provides an authenticated dashboard for users.

The ESP32 reports heartbeat, motion, and relay events, retrieves settings and commands, and acknowledges executed commands. The web application displays the latest device status, motion activity, lighting state, estimated energy use, settings, schedules, and AI prediction history.

The AI component is separate from direct lighting control. It is currently a synthetic Random Forest demo and does not turn the LED on or off.

## Main Features

- Register and monitor an ESP32 device.
- Record PIR motion events and motion detection timestamps.
- Record relay or LED ON/OFF status and its source.
- View recent motion and relay activity.
- Change between `AUTO`, `MANUAL`, and `SCHEDULE` operating modes.
- Configure motion timeout, electricity rate, schedule ON time, and schedule OFF time.
- View estimated energy use and cost for daily, monthly, or yearly periods.
- Queue `LIGHT_ON` and `LIGHT_OFF` device commands.
- Store AI prediction input, status, label, probabilities, and warnings.
- Classify synthetic lighting activity as `Efficient`, `Moderate`, or `Potentially Wasteful`.

## Technologies Used

| Area | Technology |
|---|---|
| Backend | PHP 8.4, Laravel 12 |
| Database | MySQL 8 |
| Frontend | Blade, HTML, CSS, Tailwind CSS v4 |
| Browser JavaScript | JavaScript, Chart.js, Vite |
| AI | Python, pandas, scikit-learn, Joblib |
| AI algorithm | Random Forest Classifier |
| Device/API | ESP32, PIR motion sensor, device HTTP API |

Laravel Sanctum protects the AI API routes. The device API uses the project's device authentication middleware.

## System Requirements

| Requirement | Project information |
|---|---|
| PHP | PHP 8.4 was used and verified; Composer dependencies require PHP 8.2 or newer |
| Composer | Required for Laravel dependencies |
| Node.js and npm | Required for Vite and frontend assets |
| MySQL | MySQL 8; the project database backup reports MySQL 8.0.44 |
| Python | Python environment required for the AI scripts; Python 3.14 was used in the inspected environment |
| Python packages | pandas, scikit-learn, and Joblib, with versions in `ai/requirements.txt` |
| Web browser | Required to open the Laravel dashboard |

ESP32 firmware source is not included in this repository, so firmware compilation tools are not currently defined by the project.

## Installation and Setup

### 1. Clone the repository

Clone the repository from GitHub and enter the Laravel project folder:

```bash
git clone <your-repository-url>
cd smart-lighting-iot
```

The `<your-repository-url>` value is supplied by the repository owner. It is a placeholder, not a project-specific URL.

### 2. Configure the environment

Create the local environment file:

```bash
copy .env.example .env
```

On PowerShell, this copies `.env.example` to `.env`. Review `.env` locally and keep it private.

Create an empty MySQL database, then set the database name and credentials in `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=<your_database_name>
DB_USERNAME=<your_mysql_username>
DB_PASSWORD=<your_mysql_password>
```

Do not add real credentials to `.env.example` or commit `.env` to GitHub.

### 3. Run the combined setup

The project provides a combined setup script:

```bash
composer run setup
```

Configure MySQL before running this command. `composer run setup` performs Composer installation, copies `.env.example` to `.env` only when `.env` does not exist, generates the Laravel application key, runs migrations with `--force`, installs npm packages, and builds frontend assets.

For a manual installation, use these steps in order instead:

```bash
composer install
copy .env.example .env
# Configure MySQL credentials in .env
php artisan key:generate
php artisan migrate
npm install
npm run build
```

The migrations create tables for devices, users, motion events, relay events, settings, commands, energy records, lighting episodes, AI predictions, cache, jobs, and API tokens.

### 5. Install frontend dependencies

```bash
npm install
```

Start the frontend development build:

```bash
npm run dev
```

In a second terminal, start Laravel:

```bash
php artisan serve
```

The project also defines a combined development command:

```bash
composer run dev
```

This command starts Laravel, the queue listener, Laravel Pail, and Vite together.

Build production frontend assets with:

```bash
npm run build
```

### 6. Register a device

The project has a Laravel console command for creating a prototype ESP32 device:

```bash
php artisan device:register
```

This command creates a device record and prints a plain device token once. Store that token securely and do not commit it.

## Python AI Setup

### 1. Create a virtual environment

From the Laravel project root:

```bash
python -m venv .venv
```

Activate it on Windows PowerShell:

```powershell
.\.venv\Scripts\Activate.ps1
```

### 2. Install Python dependencies

```bash
python -m pip install -r ai/requirements.txt
```

The requirements file includes:

- pandas
- scikit-learn
- Joblib

### 3. Prepare real lighting episode data

With MySQL configured and the Laravel application usable:

```bash
php artisan ai:prepare-lighting-dataset
```

This command exports eligible episode data and Unknown/excluded reasons. It writes under `storage/app/lighting-ai/`.

The trusted real-dataset preparation script can then be run:

```bash
python ai/src/prepare_dataset.py
```

The script reads the Laravel export and writes prepared rows to `ai/data/real_episodes.csv`. This file is private/generated data and is excluded by the project `.gitignore`.

### 4. Generate the synthetic dataset

The synthetic pipeline can be generated from the project root:

```bash
python ai/src/generate_synthetic_dataset.py
```

The default output is:

- `ai/data/synthetic_episodes.csv`
- `ai/reports/synthetic_dataset_report.json`

This generator creates 300 test records by default: 100 for each supported class.

### 5. Train the model

To attempt real-dataset training:

```bash
python ai/src/train_model.py
```

The script uses `storage/app/lighting-ai/episodes.csv` by default. If there are no eligible labeled episodes, it refuses to create a model and reports the training reason.

The synthetic pipeline can also train a temporary 300-record model in the existing AI test suite. The saved project synthetic model is stored at:

```text
ai/synthetic_output/models/lighting-activity-rf-v1.joblib
```

### 6. Evaluate the model

Run the independent synthetic evaluation:

```bash
python ai/src/evaluate_model.py
```

The default synthetic test report is:

```text
ai/synthetic_output/reports/independent_evaluation_report.json
```

### 7. Run a direct prediction

Use the prediction script with example values:

```bash
python ai/src/predict.py --duration 180 --motion-reports 5 --true-motions 3 --false-motions 2 --first-motion 10 --relay-source automatic
```

The script loads `ai/synthetic_output/models/lighting-activity-rf-v1.joblib` and prints JSON containing a label and class probabilities.

### How Laravel uses AI

The `/api/ai/predictions` routes accept prediction requests, create an `AiPrediction` record, and dispatch `RunAiPrediction` to a Laravel queue job.

The job calls `PythonPredictionService`, which runs `ai/src/predict.py` using the configured Python executable and model paths. Laravel validates the returned label and probabilities, then stores the completed or failed result in MySQL.

Configure these values in the local `.env` if their paths or timeout differ:

- `LIGHTING_AI_PYTHON_PATH`
- `LIGHTING_AI_PREDICT_SCRIPT`
- `LIGHTING_AI_MODEL_PATH`
- `LIGHTING_AI_PREDICT_TIMEOUT`
- `LIGHTING_AI_DEMO_MODE`

Do not publish private `.env` values or paths.

## ESP32 Setup

### Hardware represented by the project

The prototype is designed around:

- An ESP32 device;
- A PIR motion sensor;
- A relay/LED status input or output;
- A power supply suitable for the selected device and circuit;
- An API connection back to Laravel.

### Existing firmware support

The repository currently contains Laravel API routes and database models, but it does not include ESP32 firmware source.

The application accepts the following device API operations:

- `/api/time`
- `/api/device/heartbeat`
- `/api/device/motion`
- `/api/device/relay`
- `/api/device/commands`
- `/api/device/settings`
- `/api/device/commands/{commandId}/ack`

The project documentation requires new firmware to send unique event IDs, session IDs, sequence numbers, timestamps, operating mode, motion timeout, and relay source when available.

### What has not been implemented here

- ESP32 firmware source is not included.
- AC lighting wiring is not defined by this repository.
- Persistent firmware retry queues and reboot-session handling are not verified.
- Physical relay hardware behavior is not verified by this Laravel project.
- Do not assume that the Python prediction output changes the light automatically.

Before connecting real electrical hardware, review electrical safety requirements and confirm a suitable relay or LED circuit separately.

## AI Limitations

The current Random Forest model is based on synthetic demo data only.

- The synthetic dataset contains 300 records.
- It contains 100 records from each of the three labels.
- A chronological split uses 240 records for training and 60 for testing.
- The synthetic model uses 300 decision trees.
- The current real-data preparation report has zero eligible episodes.
- The synthetic test report is for pipeline testing and does not establish real-world accuracy.
- Rule-generated labels are policy-derived targets, not independent real-world ground truth.

AI predictions are informational. They are stored for display and testing. They do not directly turn the LED on or off. Relay ON/OFF commands remain separate from the AI prediction process.

## Project Structure

```text
app/
  Console/Commands/       Device registration and data-generation commands
  Http/Controllers/       Web and API request handling
  Jobs/                   Queue job for AI prediction
  Models/                 Eloquent database models
  Services/               Laravel-to-Python process service
ai/
  src/                    Dataset, training, evaluation, and prediction scripts
  data/                   Synthetic and real dataset locations
  reports/                Preparation and evaluation reports
  synthetic_output/       Synthetic model and reports
config/                   Laravel configuration, including lighting_ai.php
database/
  migrations/             Database table definitions
  seeders/                Database seed definitions
resources/
  css/                    Tailwind CSS and custom CSS
  js/                     JavaScript and Chart.js code
  views/                  Blade dashboard and authentication views
routes/                   Web and API routes
storage/app/lighting-ai/  Generated Laravel dataset export
storage/logs/             Runtime Laravel logs
public/                   Public Laravel files and compiled assets
scripts/                  Python and Laravel AI training scripts; includes train_lighting_activity.py
tests/                    Laravel PHPUnit tests
docs/                     Project documentation
```

Important AI files:

- `ai/src/generate_synthetic_dataset.py`
- `ai/src/prepare_dataset.py`
- `ai/src/train_model.py`
- `ai/src/evaluate_model.py`
- `ai/src/predict.py`
- `ai/requirements.txt`
- `ai/reports/`
- `ai/synthetic_output/models/lighting-activity-rf-v1.joblib`

## Testing and Troubleshooting

### Laravel tests

```bash
php artisan test
```

### AI pipeline tests

From the project root, with Python dependencies and the Python environment ready:

```bash
python -m unittest discover -s ai/tests -p "test_*.py"
```

### Common issues

**The database connection fails**

- Confirm MySQL is running.
- Confirm `.env` contains the correct MySQL host, port, database name, username, and password.
- Run `php artisan config:clear` after changing database settings.

**Frontend assets do not appear**

- Run `npm install`.
- Run `npm run dev` or `npm run build`.
- Confirm `@vite(...)` is used by the Blade layout.

**The AI prediction script cannot find Python or the model**

- Confirm `LIGHTING_AI_PYTHON_PATH`, `LIGHTING_AI_PREDICT_SCRIPT`, and `LIGHTING_AI_MODEL_PATH` in `.env`.
- Confirm the model exists at `ai/synthetic_output/models/lighting-activity-rf-v1.joblib`.
- Confirm Python dependencies are installed.

**Training reports no eligible real episodes**

This is the current expected dataset status. The export currently does not contain enough reliable real-world metadata or verified labels to train a defensible real-data model.

**The queue prediction remains pending**

Run the Laravel queue listener:

```bash
php artisan queue:listen --tries=1 --timeout=0
```

For local development, `composer run dev` also starts the queue listener.

## Project Status and Limitations

SmartBiz is a functional Laravel prototype with MySQL-backed device events, web pages, settings, commands, and synthetic AI prediction history.

Current limitations include:

- No ESP32 firmware source in the repository.
- No verified real-world AI training dataset.
- Synthetic AI evaluation only.
- Energy values are estimated values, not measured electrical consumption.
- Motion timestamps may represent Laravel receipt time rather than exact sensor event time.
- Relay transition data may not prove complete physical ON duration.
- AI predictions do not control the LED.
- Sanitized database backups can be added later, but the repository should not publish private database exports or real episode data.

## License

No project-specific SmartBiz license file was verified in this repository. Laravel's framework license does not automatically assign a license to this SmartBiz project.

No license claim is made until a project owner adds a license file or states a license explicitly.

## Additional Documentation

See [docs/lighting-ai.md](docs/lighting-ai.md) for the AI dataset eligibility and event metadata documentation.

See [SMARTBIZ_TECHNOLOGY_AND_CODE_EXPLANATION.md](SMARTBIZ_TECHNOLOGY_AND_CODE_EXPLANATION.md) for a technology and source-code explanation.
