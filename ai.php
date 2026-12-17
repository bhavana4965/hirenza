<?php
declare(strict_types=1);

function groq_request(string $prompt, float $temperature = 0.2): ?array {
    $apiKey = function_exists('app_env') ? app_env('GROQ_API_KEY') : trim((string)getenv('GROQ_API_KEY'));
    if ($apiKey === '') {
        return null;
    }
    $model = (function_exists('app_env') ? app_env('GROQ_MODEL') : trim((string)getenv('GROQ_MODEL'))) ?: 'llama-3.3-70b-versatile';
    $payload = json_encode([
        'model' => $model,
        'temperature' => $temperature,
        'messages' => [
            ['role' => 'system', 'content' => 'Return valid JSON only. Do not use markdown fences.'],
            ['role' => 'user', 'content' => $prompt],
        ],
        'response_format' => ['type' => 'json_object'],
    ]);
    $body = false;
    if (function_exists('curl_init')) {
        $ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
    } elseif (ini_get('allow_url_fopen') && in_array('https', stream_get_wrappers(), true)) {
        $caFile = 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt';
        $sslOpts = ['verify_peer' => true, 'verify_peer_name' => true];
        if (is_file($caFile)) $sslOpts['cafile'] = $caFile;
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Authorization: Bearer {$apiKey}\r\nContent-Type: application/json\r\n",
                'content' => (string)$payload,
                'ignore_errors' => true,
                'timeout' => 30,
            ],
            'ssl' => $sslOpts,
        ]);
        $body = @file_get_contents('https://api.groq.com/openai/v1/chat/completions', false, $ctx);
    }
    if (!is_string($body)) return null;
    $response = json_decode($body, true);
    $content = $response['choices'][0]['message']['content'] ?? null;
    return is_string($content) ? json_decode($content, true) : null;
}

function build_technical_question_bank(): array {
    return [
        'php' => [
            [
                'topic' => 'PHP Security & PDO',
                'mcq_text' => 'When executing a dynamic MySQL query in PHP with user-supplied search filters, which approach best prevents SQL injection?',
                'options' => [
                    'Escape single quotes manually with addslashes() before string concatenation',
                    'Bind parameters using prepared statements via PDO::prepare() and execute()',
                    'Pass user input through htmlspecialchars() before embedding it in SQL',
                    'Disable PDO exceptions and rely on database user permissions alone',
                ],
                'correct' => 'Bind parameters using prepared statements via PDO::prepare() and execute()',
                'short_text' => 'Explain how you handle database parameterization, strict typing (declare(strict_types=1)), and error handling in a PHP 8 backend service.',
                'rubric' => 'Covers PDO prepared statements, strict types, validation at boundaries, and logging exceptions without leaking sensitive SQL errors.',
            ],
            [
                'topic' => 'PHP Architecture',
                'mcq_text' => 'In a PHP application using Composer, what is the primary benefit of PSR-4 autoloading?',
                'options' => [
                    'It compiles PHP scripts directly into native machine binaries',
                    'It maps namespaces cleanly to directory paths so classes load automatically on demand',
                    'It caches all HTTP API responses in Redis without configuration',
                    'It converts synchronous PHP requests into multi-threaded OS processes',
                ],
                'correct' => 'It maps namespaces cleanly to directory paths so classes load automatically on demand',
                'short_text' => 'How would you structure dependency management and class autoloading when refactoring a legacy procedural PHP codebase?',
                'rubric' => 'Mentions Composer, PSR-4 namespaces, separating routing/controllers/services, and automated tests before refactoring.',
            ],
        ],
        'laravel' => [
            [
                'topic' => 'Laravel Eloquent',
                'mcq_text' => 'A Laravel endpoint slows down because iterating over 100 orders executes a separate query for each customer name. Which fix resolves this N+1 problem?',
                'options' => [
                    'Replace GET routes with POST routes in web.php',
                    'Eager load the relationship using Order::with("customer")->get()',
                    'Increase PHP memory_limit to 2G in php.ini',
                    'Disable Eloquent timestamps on the Order model',
                ],
                'correct' => 'Eager load the relationship using Order::with("customer")->get()',
                'short_text' => 'Describe how you diagnose and fix N+1 query bottlenecks in Laravel Eloquent while keeping response payloads lean.',
                'rubric' => 'Identifies with() eager loading, query logging/Telescope/Debugbar, and selecting only needed columns or pagination.',
            ],
        ],
        'wordpress' => [
            [
                'topic' => 'WordPress Security & Hooks',
                'mcq_text' => 'Which safeguard should be verified before processing a custom admin form submission in a WordPress plugin or theme?',
                'options' => [
                    'Verify a WordPress nonce (wp_verify_nonce / check_admin_referer) and user capability via current_user_can()',
                    'Store the submitted POST fields directly in wp_options using update_option()',
                    'Disable wp_enqueue_script() on the admin screen during POST requests',
                    'Rename wp-config.php to prevent unauthorized form submissions',
                ],
                'correct' => 'Verify a WordPress nonce (wp_verify_nonce / check_admin_referer) and user capability via current_user_can()',
                'short_text' => 'Explain the difference between WordPress actions and filters and how you secure custom plugin endpoints.',
                'rubric' => 'Explains add_action vs add_filter (returning modified value), nonces for CSRF, capability checks, and input sanitization/escaping.',
            ],
        ],
        'javascript' => [
            [
                'topic' => 'JavaScript Async & Event Loop',
                'mcq_text' => 'Which statement accurately describes Promise.all() compared to sequential await calls in JavaScript?',
                'options' => [
                    'Promise.all() runs independent async operations concurrently and rejects immediately if any promise rejects',
                    'Promise.all() forces promises to execute strictly one after another in order',
                    'Promise.all() automatically retries failed network requests three times',
                    'Sequential await is always faster because it avoids microtask queueing',
                ],
                'correct' => 'Promise.all() runs independent async operations concurrently and rejects immediately if any promise rejects',
                'short_text' => 'How do you handle partial failures when calling multiple independent APIs concurrently in JavaScript?',
                'rubric' => 'Compares Promise.all vs Promise.allSettled, try/catch error handling, timeouts/AbortController, and avoiding race conditions.',
            ],
        ],
        'typescript' => [
            [
                'topic' => 'TypeScript Type Safety',
                'mcq_text' => 'Why is using unknown preferred over any when handling unvalidated JSON API responses in TypeScript?',
                'options' => [
                    'unknown skips compilation checks so properties can be accessed freely',
                    'unknown forces explicit runtime narrowing or type guards before accessing properties safely',
                    'unknown automatically generates OpenAPI documentation at build time',
                    'any prevents null values while unknown allows implicit coercions',
                ],
                'correct' => 'unknown forces explicit runtime narrowing or type guards before accessing properties safely',
                'short_text' => 'Explain how you use discriminated unions and type guards in TypeScript to model API success and error states safely.',
                'rubric' => 'Demonstrates tagged unions (status/kind discriminant), narrowing, and runtime validation vs unsafe type assertions.',
            ],
        ],
        'react' => [
            [
                'topic' => 'React Rendering & Hooks',
                'mcq_text' => 'In React, why should list items in .map() use a stable unique ID as the key prop rather than the array index?',
                'options' => [
                    'Array indexes cause syntax errors in JSX strict mode',
                    'Stable unique keys prevent mismatched component state and unnecessary DOM re-renders when items are reordered or removed',
                    'React stores CSS variables inside the key attribute for styling',
                    'Using array index disables React event delegation on child inputs',
                ],
                'correct' => 'Stable unique keys prevent mismatched component state and unnecessary DOM re-renders when items are reordered or removed',
                'short_text' => 'How do you prevent stale closures and memory leaks inside a React useEffect hook that subscribes to events or fetches data?',
                'rubric' => 'Covers accurate dependency arrays, cleanup return functions, AbortController for in-flight fetches, and functional state updates.',
            ],
        ],
        'node' => [
            [
                'topic' => 'Node.js Performance',
                'mcq_text' => 'Why can heavy synchronous CPU computation inside a Node.js Express route degrade response time for every connected client?',
                'options' => [
                    'Node.js closes the database connection pool after synchronous loops',
                    'Long synchronous work blocks the single-threaded event loop from servicing other requests',
                    'Express rejects JSON payloads larger than 1 KB during CPU spikes',
                    'Node.js routes all traffic through browser Web Workers automatically',
                ],
                'correct' => 'Long synchronous work blocks the single-threaded event loop from servicing other requests',
                'short_text' => 'Explain how you offload CPU-intensive tasks and handle unhandled promise rejections in a Node.js service.',
                'rubric' => 'Mentions Worker Threads / background job queues, streaming/chunking, async error middleware, and graceful shutdown.',
            ],
        ],
        'python' => [
            [
                'topic' => 'Python Engineering',
                'mcq_text' => 'When processing a multi-gigabyte log file line by line in Python, why is a generator function preferred over returning a full list?',
                'options' => [
                    'Generators yield one item at a time lazily, keeping memory usage constant regardless of file size',
                    'Generators automatically parallelize loop iterations across all CPU cores',
                    'Lists in Python cannot hold string elements longer than 256 characters',
                    'Generators write intermediate output directly to SQLite by default',
                ],
                'correct' => 'Generators yield one item at a time lazily, keeping memory usage constant regardless of file size',
                'short_text' => 'Describe how you structure dependency isolation, type hints, and memory-efficient data processing in Python.',
                'rubric' => 'Covers virtual environments/pyproject/requirements pinning, typing annotations, generators/iterators, and pytest.',
            ],
        ],
        'fastapi' => [
            [
                'topic' => 'FastAPI & Validation',
                'mcq_text' => 'What happens automatically in FastAPI when an incoming JSON request body violates a Pydantic model constraint?',
                'options' => [
                    'FastAPI returns HTTP 422 Unprocessable Entity with structured field validation error details',
                    'FastAPI silently coerces invalid strings to null and continues handler execution',
                    'FastAPI restarts the Uvicorn worker process to clear invalid state',
                    'FastAPI converts the request into an HTTP 302 redirect',
                ],
                'correct' => 'FastAPI returns HTTP 422 Unprocessable Entity with structured field validation error details',
                'short_text' => 'Explain when you use async def vs def path operations in FastAPI and how dependency injection simplifies auth.',
                'rubric' => 'Distinguishes async I/O vs threadpool sync execution, Depends() for reusable auth/DB sessions, and Pydantic schemas.',
            ],
        ],
        'java' => [
            [
                'topic' => 'Java & Spring Boot',
                'mcq_text' => 'In Spring Boot, why should @Transactional boundaries typically live in the service layer rather than individual repository methods?',
                'options' => [
                    'Repositories cannot execute SQL SELECT queries without @Transactional',
                    'Service-layer transactions keep multi-repository business operations atomic so all changes commit or roll back together',
                    'Controllers ignore HTTP headers unless @Transactional is placed on the service',
                    'Database indexes are only used inside @Transactional service classes',
                ],
                'correct' => 'Service-layer transactions keep multi-repository business operations atomic so all changes commit or roll back together',
                'short_text' => 'How do you handle constructor dependency injection, transaction rollback behavior, and exception mapping in Spring Boot APIs?',
                'rubric' => 'Covers constructor injection for testability, checked vs unchecked rollback rules, and @ControllerAdvice error responses.',
            ],
        ],
        'sql' => [
            [
                'topic' => 'SQL & Query Optimization',
                'mcq_text' => 'Which query pattern commonly prevents MySQL/PostgreSQL from using a standard B-tree index on a created_at column?',
                'options' => [
                    'Using a range comparison like created_at >= "2026-01-01"',
                    'Wrapping the indexed column in a function such as YEAR(created_at) = 2026 in the WHERE clause',
                    'Selecting only two columns instead of SELECT *',
                    'Adding an ORDER BY created_at DESC clause with LIMIT 20',
                ],
                'correct' => 'Wrapping the indexed column in a function such as YEAR(created_at) = 2026 in the WHERE clause',
                'short_text' => 'Walk through how you use EXPLAIN to diagnose a slow SQL join and design a composite index safely.',
                'rubric' => 'Checks EXPLAIN rows/type/key, sargable predicates, leftmost prefix order on composite indexes, and avoiding over-indexing writes.',
            ],
            [
                'topic' => 'Database Integrity',
                'mcq_text' => 'When transferring funds or deducting inventory between two tables in SQL, why must both updates run inside an explicit database transaction?',
                'options' => [
                    'To ensure atomicity so neither partial update persists if the second statement fails',
                    'To compress table rows automatically on disk after each update',
                    'To bypass foreign key constraints during high-concurrency writes',
                    'To convert InnoDB tables into temporary in-memory tables',
                ],
                'correct' => 'To ensure atomicity so neither partial update persists if the second statement fails',
                'short_text' => 'Compare INNER JOIN vs LEFT JOIN when filtering nullable right-table columns in WHERE vs ON clauses.',
                'rubric' => 'Explains how WHERE conditions on right-table columns turn a LEFT JOIN into an effective INNER JOIN unless placed in ON.',
            ],
        ],
        'rest' => [
            [
                'topic' => 'REST API Design',
                'mcq_text' => 'Which HTTP status code is most appropriate when a REST API client sends valid JSON syntax that violates a domain validation rule (e.g., end date before start date)?',
                'options' => [
                    '200 OK with an empty response body',
                    '422 Unprocessable Entity (or 400 Bad Request) with field-level validation details',
                    '301 Moved Permanently',
                    '502 Bad Gateway',
                ],
                'correct' => '422 Unprocessable Entity (or 400 Bad Request) with field-level validation details',
                'short_text' => 'How do you design idempotent payment/order creation endpoints and cursor-based pagination in REST APIs?',
                'rubric' => 'Covers Idempotency-Key headers/unique constraints for safe retries and cursor vs offset pagination trade-offs at scale.',
            ],
        ],
        'docker' => [
            [
                'topic' => 'Docker & Containers',
                'mcq_text' => 'In a Dockerfile, why should dependency manifests (such as package.json or composer.json) be copied and installed BEFORE copying the rest of the source code?',
                'options' => [
                    'Docker refuses to run ADD or COPY on subdirectories otherwise',
                    'It preserves Docker build layer caching so dependency layers are only rebuilt when manifests change',
                    'Installing dependencies after copying source deletes environment variables',
                    'Containers cannot expose network ports unless manifests come first',
                ],
                'correct' => 'It preserves Docker build layer caching so dependency layers are only rebuilt when manifests change',
                'short_text' => 'Explain how multi-stage Docker builds reduce image size and security surface area in production.',
                'rubric' => 'Separating build/compile dependencies from slim runtime base images, non-root users, and .dockerignore hygiene.',
            ],
        ],
        'aws' => [
            [
                'topic' => 'Cloud & AWS Architecture',
                'mcq_text' => 'Following the principle of least privilege in AWS, how should an EC2 or ECS service obtain credentials to read from an S3 bucket?',
                'options' => [
                    'Commit the root AWS access key inside the application repository',
                    'Attach a scoped IAM role to the compute resource so short-lived credentials are issued automatically',
                    'Make the S3 bucket publicly readable over HTTP',
                    'Share a single static admin IAM user key across all environments',
                ],
                'correct' => 'Attach a scoped IAM role to the compute resource so short-lived credentials are issued automatically',
                'short_text' => 'How do you design high availability and secret management for a cloud web application deployed on AWS/Azure/GCP?',
                'rubric' => 'Mentions multi-AZ load balancing/RDS failover, IAM roles, Secrets Manager/Parameter Store, health checks, and observability.',
            ],
        ],
        'git' => [
            [
                'topic' => 'Git & Code Workflow',
                'mcq_text' => 'Which Git practice prevents accidentally rewriting commit history already shared with teammates?',
                'options' => [
                    'Always force-push with git push --force directly to main',
                    'Avoid rebasing shared branches like main and use git revert instead of reset for pushed commits',
                    'Delete the .git folder before every pull request',
                    'Commit all secrets into a separate tracked branch',
                ],
                'correct' => 'Avoid rebasing shared branches like main and use git revert instead of reset for pushed commits',
                'short_text' => 'Describe your branching, pull-request review, and conflict-resolution workflow in Git.',
                'rubric' => 'Covers feature branches, small atomic commits, clean PR descriptions/tests, and resolving merge conflicts carefully.',
            ],
        ],
        'testing' => [
            [
                'topic' => 'Testing & Quality Assurance',
                'mcq_text' => 'Why should an engineering team combine fast unit tests with focused integration tests instead of relying solely on end-to-end UI tests?',
                'options' => [
                    'Unit tests cannot assert return values in strongly typed languages',
                    'Unit and integration tests isolate defects quickly with low flakiness, while fewer E2E tests verify critical user journeys',
                    'End-to-end tests require disabling database indexes during execution',
                    'Integration tests eliminate the need for code reviews or CI pipelines',
                ],
                'correct' => 'Unit and integration tests isolate defects quickly with low flakiness, while fewer E2E tests verify critical user journeys',
                'short_text' => 'How do you decide what belongs in unit tests vs integration/E2E tests when shipping a critical feature under tight deadlines?',
                'rubric' => 'Explains testing pyramid, deterministic isolation of external APIs, real DB checks for queries, and critical-path E2E coverage.',
            ],
        ],
        'security' => [
            [
                'topic' => 'Application Security',
                'mcq_text' => 'Which mechanism specifically protects authenticated browser POST forms against Cross-Site Request Forgery (CSRF)?',
                'options' => [
                    'Validating an unpredictable per-session CSRF token submitted with every state-changing POST request',
                    'Using GET requests instead of POST for account updates',
                    'Base64-encoding the user ID in a hidden HTML input',
                    'Allowing Access-Control-Allow-Origin: * on all private endpoints',
                ],
                'correct' => 'Validating an unpredictable per-session CSRF token submitted with every state-changing POST request',
                'short_text' => 'Explain how you defend a web application against XSS, CSRF, and broken access control (IDOR).',
                'rubric' => 'Covers output escaping (htmlspecialchars/CSP), CSRF tokens + SameSite cookies, and server-side ownership/role authorization.',
            ],
        ],
        'ai' => [
            [
                'topic' => 'AI & LLM Integration',
                'mcq_text' => 'When calling an external LLM API to return structured JSON in production, what resilience pattern prevents user-facing crashes if the API times out or returns malformed output?',
                'options' => [
                    'Trust the raw string directly inside eval() without validation',
                    'Validate parsed schema strictly with explicit timeouts and a deterministic fallback path',
                    'Increase LLM temperature to 2.0 so malformed responses self-correct',
                    'Disable HTTPS certificate verification on outbound API requests',
                ],
                'correct' => 'Validate parsed schema strictly with explicit timeouts and a deterministic fallback path',
                'short_text' => 'How do you prevent prompt injection, enforce structured output reliability, and control token latency in AI-powered workflows?',
                'rubric' => 'Covers separating system/user data, schema validation, bounded timeouts, graceful fallback, and audit logging.',
            ],
        ],
        'network' => [
            [
                'topic' => 'Routing, VLANs & Subnetting',
                'mcq_text' => 'In an enterprise campus network, why do engineers segment departments into separate VLANs paired with dedicated IP subnets and firewall ACLs?',
                'options' => [
                    'To double physical Ethernet cable throughput on each port',
                    'To isolate broadcast domains, contain lateral security movement, and enforce granular traffic policies',
                    'To bypass DNS resolution across all internal workstations',
                    'To allow DHCP servers to assign identical IPs to every host',
                ],
                'correct' => 'To isolate broadcast domains, contain lateral security movement, and enforce granular traffic policies',
                'short_text' => 'Walk through how you troubleshoot intermittent packet loss and latency across a multi-site VPN or BGP-routed enterprise network.',
                'rubric' => 'Covers traceroute/MTR, interface counters/CRC errors, MTU/fragmentation checks, BGP/OSPF route stability, and firewall session logs.',
            ],
        ],
        'ba' => [
            [
                'topic' => 'Requirements & Process Analysis',
                'mcq_text' => 'During discovery for a cross-departmental workflow upgrade, two business units request contradictory approval rules. What should a Senior Business Analyst do first?',
                'options' => [
                    'Pick the rule requested by whichever department sent the last email',
                    'Map both As-Is processes, quantify business/compliance impact, facilitate an alignment session, and document the signed-off To-Be workflow',
                    'Defer all requirements clarification until User Acceptance Testing (UAT)',
                    'Remove approval steps completely from the BRD without stakeholder review',
                ],
                'correct' => 'Map both As-Is processes, quantify business/compliance impact, facilitate an alignment session, and document the signed-off To-Be workflow',
                'short_text' => 'How do you translate ambiguous executive objectives into testable functional requirements, BPMN flows, and clear UAT acceptance criteria?',
                'rubric' => 'Covers stakeholder interviews, As-Is/To-Be mapping, edge-case identification, traceability matrix, and measurable acceptance criteria.',
            ],
        ],
        'accounting' => [
            [
                'topic' => 'General Ledger & Reconciliation',
                'mcq_text' => 'During month-end close, a supplier invoice for December services arrives on January 3 before books close. Under accrual accounting, how should it be recorded?',
                'options' => [
                    'Ignore the invoice completely until the next fiscal year',
                    'Record an accrued expense liability in December so the expense matches the accounting period when services were rendered',
                    'Record the amount directly as revenue in December',
                    'Debit Accounts Receivable and skip general ledger review',
                ],
                'correct' => 'Record an accrued expense liability in December so the expense matches the accounting period when services were rendered',
                'short_text' => 'Explain your month-end close checklist for bank reconciliations, accrual entries, AP/AR aging review, and audit trail documentation.',
                'rubric' => 'Covers cut-off testing, bank reconciliation timing differences, accrual/prepaid schedules, tax compliance checks, and supporting vouchers.',
            ],
        ],
        'recruiting' => [
            [
                'topic' => 'Candidate Sourcing & Qualification',
                'mcq_text' => 'A hiring manager opens a niche technical role and rejects the first 5 candidates because "the must-have skills were missing." What is the highest-leverage next step for a Talent Acquisition specialist?',
                'options' => [
                    'Continue sending 20 more unscreened profiles using the same keyword string',
                    'Conduct a brief calibration session to separate non-negotiable skills from nice-to-haves, refine Boolean sourcing, and screen against scorecard criteria',
                    'Lower compensation silently on the job posting',
                    'Schedule full panel interviews without resume screening',
                ],
                'correct' => 'Conduct a brief calibration session to separate non-negotiable skills from nice-to-haves, refine Boolean sourcing, and screen against scorecard criteria',
                'short_text' => 'How do you build a diverse passive candidate pipeline for a hard-to-fill role and prevent late-stage offer drop-offs?',
                'rubric' => 'Covers intake calibration, Boolean/X-ray sourcing, structured screening, early compensation/notice validation, and closing cadence.',
            ],
        ],
    ];
}

function build_communication_questions(string $roleTitle, string $primarySkill): array {
    $roleLabel = $roleTitle !== '' ? $roleTitle : 'this role';
    $skillLabel = $primarySkill !== '' ? $primarySkill : 'core technical systems';
    return [
        [
            'topic' => 'Stakeholder Communication',
            'mcq_text' => "As a {$roleLabel}, a non-technical stakeholder asks why a feature involving {$skillLabel} requires extra time for validation and refactoring. What is the most effective response?",
            'options' => [
                'Share raw stack traces and internal code diffs so they figure out the complexity themselves',
                'Explain the business risk (reliability, security, or rework cost) in plain language, present clear trade-off options, and confirm timeline impact',
                'Promise the original deadline without adjusting scope and skip automated testing',
                'Delay answering until after the sprint ends to avoid scope discussions',
            ],
            'correct' => 'Explain the business risk (reliability, security, or rework cost) in plain language, present clear trade-off options, and confirm timeline impact',
            'short_text' => "Explain a complex technical trade-off involving {$skillLabel} for a {$roleLabel} to a non-technical stakeholder in 3-4 clear sentences.",
            'rubric' => 'Avoids unnecessary jargon, highlights business/user impact, compares options clearly, and states a concrete recommendation.',
        ],
        [
            'topic' => 'Incident & Risk Communication',
            'mcq_text' => "During a release for {$roleLabel}, an unexpected defect impacts {$skillLabel} in staging/production. What should your first status update to leads and stakeholders include?",
            'options' => [
                'A summary of who caused the bug without mentioning user impact',
                'Current user impact, immediate mitigation/rollback status, known facts vs unknowns, and the time of the next update',
                'Wait until the root cause is 100% resolved hours later before notifying anyone',
                'A copy of the entire server configuration file with no summary',
            ],
            'correct' => 'Current user impact, immediate mitigation/rollback status, known facts vs unknowns, and the time of the next update',
            'short_text' => "How do you communicate an unexpected delivery delay or production incident related to {$skillLabel} while maintaining stakeholder trust?",
            'rubric' => 'Proactive early notice, transparent impact assessment, mitigation plan, clear ownership, and scheduled follow-up cadence.',
        ],
        [
            'topic' => 'Requirements Clarification',
            'mcq_text' => "While reviewing a requirement for {$roleLabel}, you notice conflicting acceptance criteria around {$skillLabel}. Which action demonstrates strong written communication?",
            'options' => [
                'Implement your favorite interpretation silently and mention it only after QA testing',
                'Summarize the specific ambiguity concisely, propose 2 concrete options with implications, and tag the product/business owner for sign-off',
                'Block the entire project indefinitely without proposing next steps',
                'Ask a vague "this requirement does not make sense" message with no context',
            ],
            'correct' => 'Summarize the specific ambiguity concisely, propose 2 concrete options with implications, and tag the product/business owner for sign-off',
            'short_text' => "Describe how you clarify ambiguous requirements and align cross-functional teammates when working as a {$roleLabel}.",
            'rubric' => 'Frames exact conflict, proposes actionable options, documents confirmed decisions in tickets/specs, and confirms edge cases.',
        ],
    ];
}

function skill_to_bank_keys(string $skill): array {
    $s = strtolower(trim($skill));
    $map = [
        'php' => ['php'],
        'laravel' => ['laravel', 'php'],
        'wordpress' => ['wordpress', 'php'],
        'symfony' => ['php'],
        'composer' => ['php'],
        'javascript' => ['javascript'],
        'jquery' => ['javascript'],
        'typescript' => ['typescript', 'javascript'],
        'react' => ['react', 'javascript'],
        'next.js' => ['react', 'javascript'],
        'vue' => ['javascript'],
        'angular' => ['typescript', 'javascript'],
        'node' => ['node', 'javascript'],
        'node.js' => ['node', 'javascript'],
        'python' => ['python'],
        'fastapi' => ['fastapi', 'python'],
        'django' => ['python'],
        'flask' => ['python'],
        'java' => ['java'],
        'spring' => ['java'],
        'spring boot' => ['java'],
        'sql' => ['sql'],
        'mysql' => ['sql'],
        'postgresql' => ['sql'],
        'database' => ['sql'],
        'rest' => ['rest'],
        'rest apis' => ['rest'],
        'api' => ['rest'],
        'microservices' => ['rest'],
        'system design' => ['rest'],
        'docker' => ['docker'],
        'kubernetes' => ['docker', 'aws'],
        'ci/cd' => ['docker', 'git'],
        'aws' => ['aws'],
        'azure' => ['aws'],
        'gcp' => ['aws'],
        'git' => ['git'],
        'testing' => ['testing'],
        'qa' => ['testing'],
        'unit testing' => ['testing'],
        'selenium' => ['testing'],
        'security' => ['security'],
        'authentication' => ['security'],
        'machine learning' => ['ai', 'python'],
        'langchain' => ['ai', 'python'],
        'agentic ai' => ['ai', 'python'],
        'ai' => ['ai'],
        'database' => ['sql'],
        'stored procedures' => ['sql'],
        'etl' => ['sql'],
        't-sql' => ['sql'],
        'pl/sql' => ['sql'],
        'normalization' => ['sql'],
        'indexing' => ['sql'],
        'network' => ['network'],
        'tcp/ip' => ['network'],
        'vlan' => ['network'],
        'subnetting' => ['network'],
        'bgp' => ['network'],
        'ospf' => ['network'],
        'firewall' => ['network', 'security'],
        'vpn' => ['network', 'security'],
        'routing' => ['network'],
        'business analyst' => ['ba'],
        'brd' => ['ba'],
        'bpmn' => ['ba'],
        'uat' => ['ba'],
        'user stories' => ['ba'],
        'gap analysis' => ['ba'],
        'requirements' => ['ba'],
        'accountant' => ['accounting'],
        'accounting' => ['accounting'],
        'general ledger' => ['accounting'],
        'gaap' => ['accounting'],
        'ifrs' => ['accounting'],
        'reconciliation' => ['accounting'],
        'month-end close' => ['accounting'],
        'tax' => ['accounting'],
        'talent acquisition' => ['recruiting'],
        'recruiter' => ['recruiting'],
        'boolean search' => ['recruiting'],
        'sourcing' => ['recruiting'],
        'offer negotiation' => ['recruiting'],
        'ats' => ['recruiting'],
        'screening' => ['recruiting'],
    ];
    if (isset($map[$s])) return $map[$s];
    foreach ($map as $needle => $keys) {
        if (str_contains($s, $needle)) return $keys;
    }
    return [];
}

function fallback_questions(string $content, int $count, string $difficulty, string $type, array $dimensions = [], string $roleTitle = '', string $topicFocus = ''): array {
    $content = clean_utf8_text($content);
    $roleTitle = clean_utf8_text($roleTitle);
    $topicFocus = trim(clean_utf8_text($topicFocus));
    $genericLabels = [
        'core technical knowledge', 'tools & development practices', 'structured problem solving',
        'debugging & root-cause analysis', 'testing & quality engineering', 'documentation & ownership',
        'team collaboration',
    ];
    $topicSkills = [];
    if ($topicFocus !== '' && function_exists('extract_reference_skills')) {
        foreach (extract_reference_skills($topicFocus) as $ts) {
            if (strcasecmp($ts, 'Communication') !== 0 && !str_contains(strtolower($ts), 'communication')) {
                $topicSkills[] = $ts;
            }
        }
    }
    $jdSkills = [];
    if (function_exists('extract_reference_skills')) {
        foreach (extract_reference_skills($roleTitle . "\n" . $content) as $rs) {
            if (strcasecmp($rs, 'Communication') !== 0 && !str_contains(strtolower($rs), 'communication')) {
                $jdSkills[] = $rs;
            }
        }
    }
    $dimSkills = [];
    foreach ($dimensions as $dim) {
        foreach ((array)($dim['skills'] ?? []) as $sk) {
            $name = trim((string)($sk['name'] ?? ''));
            if ($name === '' || strcasecmp($name, 'Communication') === 0 || str_contains(strtolower($name), 'communication')) {
                continue;
            }
            if ($jdSkills && in_array(strtolower($name), $genericLabels, true)) {
                continue;
            }
            $dimSkills[] = $name;
        }
    }
    // Prioritize skills explicitly named in the JD/role title ahead of secondary dimension skills
    usort($jdSkills, static function (string $a, string $b) use ($roleTitle): int {
        $inRoleA = ($roleTitle !== '' && stripos($roleTitle, $a) !== false) ? 0 : 1;
        $inRoleB = ($roleTitle !== '' && stripos($roleTitle, $b) !== false) ? 0 : 1;
        return $inRoleA <=> $inRoleB;
    });
    $skillList = array_values(array_unique(array_filter(array_merge($topicSkills, $jdSkills, $dimSkills))));
    $primarySkill = $topicSkills[0] ?? ($topicFocus !== '' ? $topicFocus : ($skillList[0] ?? ($roleTitle ?: 'Core Role Architecture')));

    $bank = build_technical_question_bank();
    // Collect per-skill pools and interleave first item from each skill so one multi-question bank doesn't crowd out other JD skills
    $perSkillPools = [];
    foreach ($skillList as $skill) {
        $itemsForSkill = [];
        foreach (skill_to_bank_keys($skill) as $bankKey) {
            foreach ($bank[$bankKey] ?? [] as $item) {
                $itemsForSkill[] = $item;
            }
        }
        if ($itemsForSkill) {
            $perSkillPools[] = $itemsForSkill;
        }
    }
    $selectedTechPool = [];
    $seenTexts = [];
    if ($topicFocus !== '') {
        $topicMcq = "When applying \"{$topicFocus}\" in a real-world" . ($roleTitle !== '' ? " {$roleTitle}" : '') . " solution, which approach best ensures reliability and correctness?";
        $seenTexts[$topicMcq] = true;
        $selectedTechPool[] = [
            'topic' => $topicFocus,
            'mcq_text' => $topicMcq,
            'options' => [
                "Design clear interfaces around {$topicFocus}, validate edge cases with automated tests, and verify error handling before release",
                "Apply {$topicFocus} changes directly in production without boundary checks or monitoring",
                "Duplicate core {$topicFocus} logic across modules to avoid writing integration tests",
                "Skip documentation and rely only on ad-hoc manual checks for {$topicFocus}",
            ],
            'correct' => "Design clear interfaces around {$topicFocus}, validate edge cases with automated tests, and verify error handling before release",
            'short_text' => "Describe your practical approach to designing, testing, and troubleshooting a deliverable focused on {$topicFocus}.",
            'rubric' => "Demonstrates clear architecture, edge-case handling, verification strategy, and operational readiness for {$topicFocus}.",
        ];
    }
    $round = 0;
    do {
        $addedInRound = false;
        foreach ($perSkillPools as $pool) {
            if (!isset($pool[$round])) continue;
            $addedInRound = true;
            $item = $pool[$round];
            if (!isset($seenTexts[$item['mcq_text']])) {
                $seenTexts[$item['mcq_text']] = true;
                $selectedTechPool[] = $item;
            }
        }
        $round++;
    } while ($addedInRound);

    // Extract concrete JD requirement lines for custom role/domain scenario questions
    $jdFocusLines = [];
    foreach (preg_split('/\r?\n/', $content) ?: [] as $rawLine) {
        $line = trim((string)preg_replace('/^[\s•·\-*]+/u', '', $rawLine));
        if (strlen($line) >= 24 && strlen($line) <= 180 && !preg_match('/^(role|position|title|location|salary|ctc)\s*:/i', $line)) {
            $jdFocusLines[] = $line;
        }
    }

    // Build custom domain-specific technical questions from actual JD skills/lines when needed
    foreach ($skillList as $idx => $skill) {
        if (count($selectedTechPool) >= $count + 2) break;
        $ctxSnippet = $jdFocusLines[$idx % max(1, count($jdFocusLines))] ?? ($roleTitle ? "delivering {$roleTitle} objectives" : 'production delivery');
        $qText = "In the {$roleTitle} role context (\"{$ctxSnippet}\"), how should {$skill} be validated before promoting changes to production?";
        if (isset($seenTexts[$qText])) continue;
        $seenTexts[$qText] = true;
        $selectedTechPool[] = [
            'topic' => $skill,
            'mcq_text' => $qText,
            'options' => [
                "Verify {$skill} behavior against edge cases, automated checks, error states, and integration contracts in staging",
                "Skip pre-release verification for {$skill} and inspect logs only if customers report outages",
                "Hardcode environment-specific configuration directly inside {$skill} logic",
                "Bypass version control and apply manual hotfixes directly on production servers",
            ],
            'correct' => "Verify {$skill} behavior against edge cases, automated checks, error states, and integration contracts in staging",
            'short_text' => "Describe a real production scenario where you applied {$skill}" . ($roleTitle ? " as a {$roleTitle}" : '') . ", including how you handled edge cases and verification.",
            'rubric' => "Provides concrete implementation steps for {$skill}, edge-case handling, monitoring, and measurable verification.",
        ];
    }

    if (!$selectedTechPool) {
        $ctxSnippet = $jdFocusLines[0] ?? ($roleTitle ?: 'this role');
        $selectedTechPool[] = [
            'topic' => $roleTitle ?: 'Role Execution',
            'mcq_text' => "When implementing a key requirement for {$roleTitle} (\"{$ctxSnippet}\"), which engineering practice best ensures maintainability?",
            'options' => [
                'Break the requirement into modular testable components, validate boundary inputs, and document acceptance checks',
                'Combine all business rules, configuration, and presentation into a single unvalidated script',
                'Skip edge-case validation to reduce initial implementation lines of code',
                'Rely strictly on manual click-through checks without reproducible verification steps',
            ],
            'correct' => 'Break the requirement into modular testable components, validate boundary inputs, and document acceptance checks',
            'short_text' => "Walk through your end-to-end approach to designing, verifying, and deploying a core deliverable for {$roleTitle}.",
            'rubric' => 'Covers requirement breakdown, architecture/security hygiene, edge-case validation, and post-release observability.',
        ];
    }

    $commPool = build_communication_questions($roleTitle, $primarySkill);
    $commCount = $count >= 2 ? max(1, min(count($commPool), (int)round($count * 0.25))) : 0;
    $techCount = max(0, $count - $commCount);

    $orderedItems = [];
    for ($i = 0; $i < $techCount; $i++) {
        $item = $selectedTechPool[$i % count($selectedTechPool)];
        $item['competency'] = 'Technical Knowledge';
        $orderedItems[] = $item;
    }
    for ($j = 0; $j < $commCount; $j++) {
        $item = $commPool[$j % count($commPool)];
        $item['competency'] = 'Communication';
        $orderedItems[] = $item;
    }

    $questions = [];
    foreach ($orderedItems as $idx => $item) {
        $qType = $type;
        if ($type === 'Mixed') {
            $qType = ($idx % 3 === 2) ? 'Short_Answer' : 'MCQ';
        }
        $isMcq = ($qType === 'MCQ');
        $options = [];
        $correct = $item['rubric'] ?? 'Clear, structured answer aligned with role expectations.';
        if ($isMcq) {
            $options = (array)($item['options'] ?? []);
            $correct = (string)($item['correct'] ?? ($options[0] ?? ''));
            // Rotate option order deterministically so correct answer isn't always first
            $optCount = count($options);
            if ($optCount > 1) {
                $shift = ($idx + 1) % $optCount;
                $options = array_merge(array_slice($options, $shift), array_slice($options, 0, $shift));
            }
        }
        $questions[] = [
            'question_type' => $qType,
            'question_text' => $isMcq ? (string)$item['mcq_text'] : (string)($item['short_text'] ?? $item['mcq_text']),
            'options' => $options,
            'correct_answer' => $correct,
            'explanation' => $isMcq
                ? 'Correct choice aligns with production standards for ' . ($item['topic'] ?? $roleTitle ?: 'the role') . '.'
                : (string)($item['rubric'] ?? 'Evaluated against technical accuracy and communication clarity.'),
            'difficulty' => $difficulty,
            'competency' => $item['competency'],
            'topic' => (string)($item['topic'] ?? $primarySkill),
            'estimated_time_seconds' => $isMcq ? 60 : 120,
            'points' => 10,
            'confidence_score' => 0.85,
        ];
    }
    return $questions;
}

function normalize_mcq_answer_against_options(array $options, string $correct): string {
    $cleanOpts = [];
    foreach ($options as $opt) {
        $val = trim((string)$opt);
        if ($val !== '') {
            $cleanOpts[] = $val;
        }
    }
    if (!$cleanOpts) {
        return trim($correct);
    }
    $target = trim($correct);
    if ($target === '') {
        return $cleanOpts[0];
    }

    $norm = static function (string $s): string {
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = preg_replace('/\s+/', ' ', trim($s)) ?? trim($s);
        return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    };
    $stripPrefix = static function (string $s): string {
        return trim((string)preg_replace('/^(?:option\s+|choice\s+)?[a-d1-4][\)\.\:\-\s]+/i', '', $s));
    };

    $targetNorm = $norm($target);
    $targetStrippedNorm = $norm($stripPrefix($target));

    foreach ($cleanOpts as $opt) {
        if ($opt === $target || $norm($opt) === $targetNorm) {
            return $opt;
        }
    }
    foreach ($cleanOpts as $opt) {
        $optStripped = $norm($stripPrefix($opt));
        if ($optStripped !== '' && ($optStripped === $targetNorm || $optStripped === $targetStrippedNorm)) {
            return $opt;
        }
    }

    // Handle letter/number references such as "A", "B)", "Option C", "2"
    if (preg_match('/^(?:option\s+|choice\s+)?([a-d1-4])[\)\.\:\-\s]*$/i', $target, $m)) {
        $key = strtoupper($m[1]);
        $map = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3, '1' => 0, '2' => 1, '3' => 2, '4' => 3];
        if (isset($map[$key], $cleanOpts[$map[$key]])) {
            return $cleanOpts[$map[$key]];
        }
    }

    foreach ($cleanOpts as $opt) {
        $optNorm = $norm($opt);
        if ($targetStrippedNorm !== '' && strlen($targetStrippedNorm) >= 4 && (str_contains($optNorm, $targetStrippedNorm) || str_contains($targetStrippedNorm, $optNorm))) {
            return $opt;
        }
    }

    return $cleanOpts[0];
}

function ai_generate_questions(string $content, int $count, string $difficulty, string $type, array $dimensions = [], string $roleTitle = '', string $topicFocus = ''): array {
    $topicFocus = trim($topicFocus);
    $dimensionText = '';
    if ($dimensions) {
        $dimensionText = "\nAssessment dimensions and weights (sum to 100):\n" . json_encode($dimensions, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        $dimensionText .= "\nDistribute technical questions across dimensions according to their weights and include dedicated Communication questions.";
    }
    $roleContext = $roleTitle !== '' ? "Target Role / Position: {$roleTitle}\n" : '';
    $topicContext = $topicFocus !== '' ? "Focus Topic / Description (Generate questions specifically aligned with this topic): {$topicFocus}\n" : '';
    $prompt = "Generate exactly {$count} unique, role-specific assessment questions covering BOTH Technical expertise and Communication skills.\n"
        . $roleContext
        . $topicContext
        . "Job Description:\n{$content}\n"
        . "Difficulty: {$difficulty}\n"
        . "Question type: {$type}{$dimensionText}\n"
        . "Requirements:\n"
        . ($topicFocus !== '' ? "- Ensure questions directly test practical knowledge, concepts, and scenarios related to \"{$topicFocus}\".\n" : '')
        . "- Include ~70-80% Technical questions (set \"competency\":\"Technical Knowledge\" and \"topic\":\"<specific skill from JD/role>\") testing real implementation, debugging, architecture, or domain scenarios for {$roleTitle}.\n"
        . "- Include ~20-30% Communication questions (at least 1 when count >= 2, with \"competency\":\"Communication\") testing stakeholder alignment, explaining technical trade-offs, incident updates, or requirements clarification specific to {$roleTitle}.\n"
        . "- Every MCQ must have 4 distinct, realistic, role-specific options and set \"correct_answer\" to the exact verbatim text of the correct option.\n"
        . 'Return JSON ONLY: {"title":"...","questions":[{"question_type":"MCQ or Short_Answer","question_text":"...","options":["..."],"correct_answer":"...","explanation":"...","difficulty":"...","competency":"Technical Knowledge or Communication","topic":"...","estimated_time_seconds":60,"points":10,"confidence_score":0.9}]}';
    $result = groq_request($prompt, 0.4);
    if ($result && isset($result['questions']) && is_array($result['questions']) && count($result['questions']) > 0) {
        $questions = [];
        foreach (array_slice($result['questions'], 0, $count) as $q) {
            if (!is_array($q) || trim((string)($q['question_text'] ?? '')) === '') continue;
            $comp = trim((string)($q['competency'] ?? 'Technical Knowledge'));
            $isComm = str_contains(strtolower($comp), 'comm');
            $qTypeOut = $type === 'Mixed' ? (string)($q['question_type'] ?? 'MCQ') : $type;
            $optsOut = $qTypeOut === 'MCQ' ? array_values(array_filter(array_map('strval', (array)($q['options'] ?? [])), static fn(string $v): bool => trim($v) !== '')) : [];
            $rawCorrect = trim((string)($q['correct_answer'] ?? ''));
            $correctOut = $qTypeOut === 'MCQ' ? normalize_mcq_answer_against_options($optsOut, $rawCorrect) : $rawCorrect;
            $questions[] = [
                'question_type' => $qTypeOut,
                'question_text' => trim((string)$q['question_text']),
                'options' => $optsOut,
                'correct_answer' => $correctOut,
                'explanation' => trim((string)($q['explanation'] ?? 'Evaluated against role standards.')),
                'difficulty' => trim((string)($q['difficulty'] ?? $difficulty)),
                'competency' => $isComm ? 'Communication' : ($comp ?: 'Technical Knowledge'),
                'topic' => trim((string)($q['topic'] ?? ($topicFocus !== '' ? $topicFocus : ($roleTitle ?: 'Role Skills')))),
                'estimated_time_seconds' => (int)($q['estimated_time_seconds'] ?? 60),
                'points' => (int)($q['points'] ?? 10),
                'confidence_score' => (float)($q['confidence_score'] ?? 0.9),
            ];
        }
        if ($questions) {
            $hasCommunication = false;
            foreach ($questions as $q) {
                if (($q['competency'] ?? '') === 'Communication') {
                    $hasCommunication = true;
                    break;
                }
            }
            if (!$hasCommunication && count($questions) >= 2) {
                $commFallback = fallback_questions($content, 2, $difficulty, $type, $dimensions, $roleTitle, $topicFocus);
                foreach ($commFallback as $cf) {
                    if (($cf['competency'] ?? '') === 'Communication') {
                        $questions[count($questions) - 1] = $cf;
                        break;
                    }
                }
            }
            return array_slice($questions, 0, $count);
        }
    }
    return fallback_questions($content, $count, $difficulty, $type, $dimensions, $roleTitle, $topicFocus);
}

function fallback_job_match(string $jd, string $resume): array {
    $tokens = static function(string $text): array {
        preg_match_all('/[a-z][a-z0-9+#.]{2,}/i', strtolower($text), $matches);
        return array_values(array_unique($matches[0]));
    };
    $jdTokens = array_fill_keys($tokens($jd), true);
    $resumeTokens = array_fill_keys($tokens($resume), true);
    $overlap = array_keys(array_intersect_key($jdTokens, $resumeTokens));
    $matched = array_slice(array_filter($overlap, fn($word) => strlen($word) > 3), 0, 12);
    $jdWords = array_slice(array_filter(array_keys($jdTokens), fn($word) => strlen($word) > 5), 0, 30);
    $matchedJdWords = array_values(array_intersect($jdWords, array_keys($resumeTokens)));
    $gaps = array_values(array_diff($jdWords, array_keys($resumeTokens)));
    $score = count($jdWords) ? round(min(100, 100 * (count($matchedJdWords) / count($jdWords)))) : 0;
    return [
        'match_score' => $score,
        'matched_skills' => array_values($matched),
        'skill_gaps' => array_slice($gaps, 0, 12),
        'jd_keyword_count' => count($jdWords),
        'matched_keyword_count' => count($matchedJdWords),
        'jd_keywords' => array_values($jdWords),
        'matched_keywords' => array_values($matchedJdWords),
        'seniority_assessment' => 'Evidence-based comparison based on the provided job description, resume, and LinkedIn profile extracts.',
    ];
}

function clean_utf8_text(string $text): string {
    if (function_exists('mb_convert_encoding')) {
        $text = (string)@mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }
    return trim($text);
}

function fallback_extract_linkedin_profile(string $text): array {
    $text = clean_utf8_text($text);
    $lines = array_values(array_filter(array_map(
        static fn(string $l): string => trim((string)preg_replace('/\s+/u', ' ', $l)),
        preg_split('/\r?\n/', $text) ?: []
    ), static fn(string $l): bool => $l !== '' && !preg_match('/^Page \d+ of \d+$/i', $l)));

    $sections = [
        'header' => [],
        'summary' => [],
        'experience' => [],
        'skills' => [],
        'certifications' => [],
        'education' => [],
    ];
    $current = 'header';
    foreach ($lines as $line) {
        $norm = strtolower(trim($line, ": \t-"));
        if (in_array($norm, ['summary', 'about', 'profile summary', 'professional summary'], true)) {
            $current = 'summary';
            continue;
        }
        if (in_array($norm, ['experience', 'work history', 'employment history', 'professional experience'], true)) {
            $current = 'experience';
            continue;
        }
        if (in_array($norm, ['top skills', 'skills', 'skills & endorsements', 'technical skills', 'core skills'], true)) {
            $current = 'skills';
            continue;
        }
        if (in_array($norm, ['certifications', 'licenses & certifications', 'licenses and certifications', 'certificates'], true)) {
            $current = 'certifications';
            continue;
        }
        if (in_array($norm, ['education', 'honors-awards', 'honors & awards', 'languages', 'publications', 'projects', 'volunteer experience', 'contact'], true)) {
            $current = ($norm === 'education') ? 'education' : 'other';
            continue;
        }
        if (!isset($sections[$current])) $sections[$current] = [];
        $sections[$current][] = $line;
    }

    $summary = trim(implode(' ', $sections['summary']));
    if ($summary === '' && !empty($sections['header'])) {
        $summary = implode(' — ', array_slice($sections['header'], 0, 3));
    }

    $workHistory = [];
    $expLines = $sections['experience'];
    $datePattern = '/\b(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\s+\d{4}\s*(?:-|–|to)\s*(?:Present|Current|(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\s+\d{4})|\b\d{4}\s*(?:-|–|to)\s*(?:Present|Current|\d{4})\b/i';
    $idx = 0;
    $totalExp = count($expLines);
    while ($idx < $totalExp && count($workHistory) < 8) {
        $line = $expLines[$idx];
        if (preg_match($datePattern, $line)) {
            $title = $idx >= 1 ? $expLines[$idx - 1] : 'Role';
            $company = $idx >= 2 ? $expLines[$idx - 2] : '';
            if (str_contains($title, ' at ')) {
                [$tPart, $cPart] = array_map('trim', explode(' at ', $title, 2));
                $title = $tPart;
                if ($company === '') $company = $cPart;
            } elseif (preg_match('/\s[|–—-]\s/', $title)) {
                $parts = preg_split('/\s[|–—-]\s/', $title, 2);
                $title = trim((string)($parts[0] ?? $title));
                if ($company === '') $company = trim((string)($parts[1] ?? ''));
            }
            $highlights = [];
            $j = $idx + 1;
            while ($j < $totalExp && !preg_match($datePattern, $expLines[$j]) && count($highlights) < 3) {
                if ($j + 1 < $totalExp && preg_match($datePattern, $expLines[$j + 1])) break;
                if ($j + 2 < $totalExp && preg_match($datePattern, $expLines[$j + 2])) break;
                $highlights[] = trim((string)preg_replace('/^[\s•·\-*]+/u', '', $expLines[$j]));
                $j++;
            }
            $workHistory[] = [
                'title' => $title,
                'company' => $company,
                'duration' => $line,
                'highlights' => implode(' ', array_filter($highlights)),
            ];
            $idx = $j;
            continue;
        }
        $idx++;
    }
    if (!$workHistory && $expLines) {
        $chunks = array_chunk($expLines, 3);
        foreach (array_slice($chunks, 0, 5) as $chunk) {
            $workHistory[] = [
                'title' => $chunk[0] ?? 'Experience',
                'company' => $chunk[1] ?? '',
                'duration' => '',
                'highlights' => $chunk[2] ?? '',
            ];
        }
    }

    $skills = [];
    foreach ($sections['skills'] as $sLine) {
        foreach (preg_split('/[,;|•·]+/u', $sLine) ?: [] as $part) {
            $clean = clean_utf8_text($part);
            if ($clean !== '' && strlen($clean) <= 50 && !preg_match('/^\d+\s+endorsement/i', $clean)) {
                $skills[] = $clean;
            }
        }
    }
    if (function_exists('extract_reference_skills')) {
        foreach (extract_reference_skills($text) as $refSkill) {
            $skills[] = clean_utf8_text((string)$refSkill);
        }
    }
    $skills = array_values(array_unique(array_filter($skills)));

    $certifications = [];
    foreach ($sections['certifications'] as $cLine) {
        $clean = clean_utf8_text((string)preg_replace('/^[\s•·\-*]+/u', '', $cLine));
        if ($clean !== '' && !preg_match('/^(Issued|Credential ID|Expires)\b/i', $clean) && strlen($clean) <= 120) {
            $certifications[] = $clean;
        }
    }
    $certifications = array_values(array_unique(array_slice($certifications, 0, 12)));

    $summaryOut = $summary !== ''
        ? (function_exists('mb_substr') ? mb_substr($summary, 0, 900, 'UTF-8') : substr($summary, 0, 900))
        : 'LinkedIn profile uploaded and parsed.';

    return [
        'summary' => clean_utf8_text($summaryOut),
        'work_history' => $workHistory,
        'skills' => array_slice($skills, 0, 25),
        'certifications' => $certifications,
    ];
}

function ai_extract_linkedin_profile(string $linkedinText): array {
    $linkedinText = clean_utf8_text($linkedinText);
    if ($linkedinText === '') {
        return ['summary' => '', 'work_history' => [], 'skills' => [], 'certifications' => []];
    }
    $excerpt = function_exists('mb_substr') ? mb_substr($linkedinText, 0, 12000, 'UTF-8') : substr($linkedinText, 0, 12000);
    $prompt = "Extract structured candidate information from this exported LinkedIn profile document. Return valid JSON ONLY in this exact format:\n"
        . '{"summary":"concise professional summary","work_history":[{"title":"...","company":"...","duration":"...","highlights":"..."}],"skills":["..."],"certifications":["..."]}'
        . "\nLinkedIn Profile Text:\n" . $excerpt;
    $ai = groq_request($prompt, 0.1);
    if (is_array($ai) && (isset($ai['summary']) || isset($ai['work_history']) || isset($ai['skills']) || isset($ai['certifications']))) {
        $workHistory = [];
        foreach ((array)($ai['work_history'] ?? []) as $item) {
            if (!is_array($item)) continue;
            $workHistory[] = [
                'title' => trim((string)($item['title'] ?? '')),
                'company' => trim((string)($item['company'] ?? '')),
                'duration' => trim((string)($item['duration'] ?? '')),
                'highlights' => trim((string)($item['highlights'] ?? '')),
            ];
        }
        $skills = array_values(array_unique(array_filter(array_map(static fn($v): string => is_scalar($v) ? trim((string)$v) : '', (array)($ai['skills'] ?? [])))));
        $certs = array_values(array_unique(array_filter(array_map(static fn($v): string => is_scalar($v) ? trim((string)$v) : '', (array)($ai['certifications'] ?? [])))));
        return [
            'summary' => trim((string)($ai['summary'] ?? '')),
            'work_history' => $workHistory,
            'skills' => $skills,
            'certifications' => $certs,
        ];
    }
    return fallback_extract_linkedin_profile($linkedinText);
}

function fallback_generate_jd_screening_questions(string $jdText, string $roleTitle = ''): array {
    $clean = trim(clean_utf8_text($jdText));
    $role = trim($roleTitle);
    if ($role === '' && preg_match('/^(?:role|position|job title|title)\s*[:\-]\s*(.+)$/im', $clean, $rm)) {
        $role = trim((string)$rm[1]);
    }
    $roleLabel = $role !== '' ? $role : 'this role';
    $questions = [];

    // Extract skills directly mentioned in the JD
    $skillHits = [];
    if (function_exists('extract_reference_skills')) {
        $skillHits = extract_reference_skills($role . "\n" . $clean);
    }
    if (!$skillHits && preg_match('/(?:skills|technologies|stack|requirements)\s*[:\-]\s*([^\n\r]+)/i', $clean, $sm)) {
        $parts = array_filter(array_map('trim', preg_split('/[,;|]/', (string)$sm[1]) ?: []));
        $skillHits = array_slice(array_values($parts), 0, 5);
    }
    $topSkills = array_slice(array_values(array_unique($skillHits)), 0, 4);
    if ($topSkills) {
        $skillsTxt = implode(', ', $topSkills);
        $questions[] = "Verified candidate has hands-on production experience in {$skillsTxt} required for {$roleLabel}";
    } else {
        $questions[] = "Verified candidate meets core technical and domain competencies for {$roleLabel}";
    }

    if (preg_match('/(\d+)\s*\+?\s*(?:years?|yrs?)/i', $clean, $ym)) {
        $yrs = (int)$ym[1];
        $questions[] = "Confirmed candidate meets the {$yrs}+ years experience requirement for {$roleLabel}";
    } else {
        $questions[] = "Confirmed total relevant experience aligns with {$roleLabel} seniority expectations";
    }

    if (preg_match('/\b(aws|azure|gcp|cloud|kubernetes|docker|ci\/cd|terraform|microservices)\b/i', $clean, $cm)) {
        $questions[] = 'Verified practical experience with cloud infrastructure, containers, or deployment workflows';
    }
    if (preg_match('/\b(sql|mysql|postgresql|mongodb|database|etl|indexing|redis|oracle)\b/i', $clean)) {
        $questions[] = 'Confirmed database schema design, querying, or data optimization background matches JD';
    }
    if (preg_match('/\b(react|angular|vue|typescript|frontend|ui|ux|css|html)\b/i', $clean)) {
        $questions[] = 'Verified frontend component architecture and responsive UI delivery experience';
    }
    if (preg_match('/\b(lead|architect|stakeholder|mentor|agile|scrum|client|communication)\b/i', $clean)) {
        $questions[] = 'Assessed communication clarity, team collaboration, and stakeholder alignment readiness';
    }
    if (preg_match('/\b(remote|hybrid|onsite|relocat|shift|travel)\b/i', $clean)) {
        $questions[] = 'Confirmed candidate availability for the role work mode, location, and schedule';
    }

    $out = [];
    $seen = [];
    foreach ($questions as $idx => $qText) {
        $norm = strtolower(trim($qText));
        if ($norm === '' || isset($seen[$norm])) continue;
        $seen[$norm] = true;
        $out[] = [
            'key' => 'jd_gen_' . (count($out) + 1),
            'label' => $qText,
            'is_generated' => true,
        ];
        if (count($out) >= 5) break;
    }
    return $out;
}

function ai_generate_jd_screening_questions(string $jdText, string $roleTitle = ''): array {
    $clean = trim(clean_utf8_text($jdText));
    if ($clean === '') {
        return [];
    }
    $excerpt = function_exists('mb_substr') ? mb_substr($clean, 0, 8000, 'UTF-8') : substr($clean, 0, 8000);
    $roleHint = trim($roleTitle) !== '' ? ('Role / Position: ' . trim($roleTitle) . "\n") : '';
    $prompt = "Based on the Job Description below, generate 4 to 5 concise, practical Recruiter phone/pre-screening checklist verification statements (e.g. 'Verified hands-on experience in ...', 'Confirmed ...'). Return valid JSON ONLY in this format:\n"
        . '{"questions":["statement 1","statement 2"]}' . "\n" . $roleHint . "Job Description:\n" . $excerpt;
    $ai = groq_request($prompt, 0.2);
    if (is_array($ai) && !empty($ai['questions']) && is_array($ai['questions'])) {
        $out = [];
        $seen = [];
        foreach ($ai['questions'] as $rawQ) {
            if (!is_scalar($rawQ)) continue;
            $label = trim((string)$rawQ);
            $norm = strtolower($label);
            if ($label === '' || isset($seen[$norm])) continue;
            $seen[$norm] = true;
            $out[] = [
                'key' => 'jd_gen_' . (count($out) + 1),
                'label' => function_exists('mb_substr') ? mb_substr($label, 0, 480, 'UTF-8') : substr($label, 0, 480),
                'is_generated' => true,
            ];
            if (count($out) >= 6) break;
        }
        if ($out) {
            return $out;
        }
    }
    return fallback_generate_jd_screening_questions($clean, $roleTitle);
}
