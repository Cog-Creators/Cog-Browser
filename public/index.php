<?php
declare(strict_types=1);

function getOrThrow(array $data, string $key) : mixed {
	if (isset($data[$key])) {
		return $data[$key];
	}
	throw new ValueError('"' . $key . '" key not available in the array.');
}

function getWithVerifiedType(array $data, string $key) : mixed {
	if (isset($data[$key])) {
		return $data[$key];
	}
	throw new ValueError('"' . $key . '" key not available in the array.');
}

function getDateTime(array $data, string $key) : DateTimeImmutable {
	if (isset($data[$key])) {
		$date = DateTimeImmutable::createFromFormat("Y-m-d\\TH:i:s.uP", $data[$key]);
		if ($date === false) {
			throw new ValueError('"' . $key . '" key is not a valid ISO8601 datetime.');
		}
		return $date;
	}
	throw new ValueError('"' . $key . '" key not available in the array.');
}

function getNullableDateTime(array $data, string $key) : ?DateTimeImmutable {
	if (array_key_exists($key, $data) && is_null($data[$key])) {
		return null;
	}
	return getDateTime($data, $key);
}

function getString(array $data, string $key, string $default = '') : string {
	if (isset($data[$key]) && is_string($data[$key])) {
		return $data[$key];
	}
	return $default;
}

function getBool(array $data, string $key, bool $default = false) : bool {
	if (isset($data[$key]) && is_bool($data[$key])) {
		return $data[$key];
	}
	return $default;
}

function getArrayOfStrings(array $data, string $key) : array {
	$output = [];
	if (
		isset($data[$key])
		&& is_array($data[$key])
		&& array_key_first($data[$key]) === 0  // verify that the array is a list
	) {
		foreach ($data[$key] as $value) {
			if (is_string($value)) {
				$output[] = $value;
			}
		}
	}
	return $output;
}

function getNullableMapOfStrings(array $data, string $key) : ?array {
	if (
		!isset($data[$key])
		|| !is_array($data[$key])
		|| array_key_first($data[$key]) === 0  // verify that the array is not a list
	) {
		return null;
	}
	$output = [];
	foreach ($data[$key] as $mapKey => $mapValue) {
		if (!is_string($mapValue)) {
			return null;
		}
		$output[$mapKey] = $mapValue;
	}
	return $output;
}

const PRIVILEGED_INTENTS = [
    'presences' => 'Guild Presences',
    'members' => 'Guild Members',
    'message_content' => 'Message Content',
];

function getPrivilegedIntentsMap(array $data, string $key) : ?array {
	$output = getNullableMapOfStrings($data, $key);
	if (is_null($output)) {
		return null;
	}
	foreach ($output as $intentName => $reason) {
		if (!array_key_exists($intentName, PRIVILEGED_INTENTS)) {
			return null;
		}
	}
	return $output;
}

function datetimecmp($a, $b) {
	if ($a == $b) {
		return 0;
	}
	return $a < $b ? -1 : 1;
}


enum SortDirection : string
{
	case Asc = 'asc';
	case Desc = 'desc';
}


enum SortCriteria : string
{
	case Names = 'names';
	case AdditionTime = 'addition_time';
	case UpdateTime = 'update_time';

	public function getDefaultSortDirection() : SortDirection {
		return match ($this) {
			static::Names => SortDirection::Asc,
			static::AdditionTime, static::UpdateTime => SortDirection::Desc,
		};
	}

	public function getSortFunction(SortDirection $direction) : mixed {
		switch ($this) {
			case static::Names:
				if ($direction === SortDirection::Asc) {
					return fn($a, $b) => strnatcasecmp($a->name, $b->name);
				}
				return fn($a, $b) => -strnatcasecmp($a->name, $b->name);
				break;
			case static::AdditionTime:
				if ($direction === SortDirection::Asc) {
					return fn($a, $b) =>
						datetimecmp($a->added_at, $b->added_at)
						?: strnatcasecmp($a->name, $b->name);
				}
				return fn($a, $b) =>
					-datetimecmp($a->added_at, $b->added_at)
					?: -strnatcasecmp($a->name, $b->name);
				break;
			case static::UpdateTime:
				if ($direction === SortDirection::Asc) {
					return fn($a, $b) =>
						datetimecmp($a->last_updated_at, $b->last_updated_at)
						?: strnatcasecmp($a->name, $b->name);
				}
				return fn($a, $b) =>
					-datetimecmp($a->last_updated_at, $b->last_updated_at)
					?: -strnatcasecmp($a->name, $b->name);
				break;
		}
	}
}


enum RepoCategory : string
{
	case Approved = 'approved';
	case Unapproved = 'unapproved';
}


enum InstallableType : string
{
	case Cog = 'COG';
	case SharedLibrary = 'SHARED_LIBRARY';
	case Unknown = 'UNKNOWN';
}


class Repo
{
	public function __construct(
		public string $url,
		public string $name,
		public RepoCategory $category,
		public DateTimeImmutable $added_at,
		public ?DateTimeImmutable $approved_at,
		public string $branch = '',
		public array $cogs = [],
	) {}

	public static function fromArray(string $url, array $data): static {
		$category = RepoCategory::from($data['rx_category'] ?? '');  // may throw ValueError
		try {
			$repo = new static(
				url: $url,
				name: getOrThrow($data, 'name'),
				category: $category,
				added_at: getDateTime($data, 'rx_added_at'),
				approved_at: getNullableDateTime($data, 'rx_approved_at'),
				branch: $data['rx_branch'] ?? '',
			);
		} catch (TypeError $e) {
			throw new ValueError("TypeError occurred while parsing: " . $e -> getMessage());
		}
		foreach ($data['rx_cogs'] ?? [] as $cogName => $cogData) {
			$repo->cogs[] = Cog::fromArray($repo, $cogName, $cogData);
		}
		return $repo;
	}

	public function __debugInfo() {
		return [
			'url' => $this->url,
			'name' => $this->name,
			'category' => $this->category,
			'added_at' => $this->added_at,
			'approved_at' => $this->approved_at,
			'branch' => $this->branch,
		];
	}
}

class Cog
{
	public string $minBotVersion = '';
	public string $maxBotVersion = '';
	public array $tags = [];
	private array $allRequirements = [];

	public function __construct(
		/** Cog name. */
		public string $name,
		public Repo $repo,
		public DateTimeImmutable $added_at,
		public DateTimeImmutable $last_updated_at,
		// Optional cog information.
		public InstallableType $type = InstallableType::Cog,
		public array $author = [],
		public string $short = '',
		public string $description = '',
		public string $endUserDataStatement = '',
		string $minBotVersion = '',
		string $maxBotVersion = '',
		public string $minPythonVersion = '',
		public bool $disabled = false,
		public bool $hidden = false,
		public array $requirements = [],
		public array $optionalPrivilegedIntents = [],
		public ?array $requiredPrivilegedIntents = null,
		public array $permissions = [],
		array $tags = [],
	) {
		$this->minBotVersion = $minBotVersion !== '0.0.0' ? $minBotVersion : '';
		$this->maxBotVersion = $maxBotVersion !== '0.0.0' ? $maxBotVersion : '';
		if ($this->minPythonVersion) {
			$this->allRequirements[] = 'Python>=' . $this->minPythonVersion;
		}
		if($this->minBotVersion === $this->maxBotVersion){
			if ($this->minBotVersion) {
				$this->allRequirements[] = 'Bot==' . $this->minBotVersion;
			}
		} else {
			if ($this->minBotVersion) {
				$this->allRequirements[] = 'Bot>=' . $this->minBotVersion;
			}
			if ($this->maxBotVersion) {
				$this->allRequirements[] = 'Bot<=' . $this->maxBotVersion;
			}
		}
		array_push($this->allRequirements, ...$requirements);
		foreach ($tags as $tagName) {
			$this->tags[] = strtolower($tagName);
		}
	}

	public static function fromArray(Repo $repo, string $name, array $data): static {
		$type = InstallableType::tryFrom(getString($data, 'type') ?: 'COG') ?? InstallableType::UNKNOWN;
		$author = getArrayOfStrings($data, 'author');
		$minPythonVersion = '';
		if (
			isset($data['min_python_version'])
			&& is_array($data['min_python_version'])
			// verify that the array is a list with 3 items
			&& array_key_first($data['min_python_version']) === 0
			&& count($data['min_python_version']) === 3
			// verify that the array contains only integers
			&& count(array_filter($data['min_python_version'], fn($v) => !is_integer($v))) === 0
		) {
			$minPythonVersion = implode('.', $data['min_python_version']);
		}
		$optionalPrivilegedIntents = getPrivilegedIntentsMap($data, 'optional_privileged_intents');
		$requiredPrivilegedIntents = getPrivilegedIntentsMap($data, 'required_privileged_intents');
		if (is_null($optionalPrivilegedIntents)) {
			$optionalPrivilegedIntents = [];
		} elseif (is_null($requiredPrivilegedIntents)) {
			// optional privileged intents cannot be specified when required aren't
			$optionalPrivilegedIntents = [];
		}
		foreach ($requiredPrivilegedIntents ?? [] as $intentName => $reason) {
			if (array_key_exists($intentName, $optionalPrivilegedIntents)) {
				// required privileged intent cannot be optional
				unset($optionalPrivilegedIntents[$intentName]);
			}
		}
		return new static(
			name: $name,
			repo: $repo,
			type: $type,
			added_at: max(getDateTime($data, 'rx_added_at'), $repo->approved_at),
			last_updated_at: max(getDateTime($data, 'rx_last_updated_at'), $repo->approved_at),
			author: getArrayOfStrings($data, 'author'),
			short: getString($data, 'short'),
			description: getString($data, 'description'),
			endUserDataStatement: getString($data, 'end_user_data_statement'),
			minBotVersion: getString($data, 'min_bot_version'),
			maxBotVersion: getString($data, 'max_bot_version'),
			minPythonVersion: $minPythonVersion,
			disabled: getBool($data, 'disabled'),
			hidden: getBool($data, 'hidden'),
			requirements: getArrayOfStrings($data, 'requirements'),
			optionalPrivilegedIntents: $optionalPrivilegedIntents,
			requiredPrivilegedIntents: $requiredPrivilegedIntents,
			permissions: getArrayOfStrings($data, 'permissions'),
			tags: getArrayOfStrings($data, 'tags'),
		);
	}

	public function getAllRequirements() : array {
		return $this->allRequirements;
	}

	public function getOptionalPrivilegedIntentLines() : array {
		$output = [];
		foreach ($this->optionalPrivilegedIntents as $intentName => $reason) {
			$friendlyIntentName = PRIVILEGED_INTENTS[$intentName];
			$output[] = "$friendlyIntentName - $reason";
		}
		return $output;
	}

	public function getRequiredPrivilegedIntentLines() : array {
		if (is_null($this->requiredPrivilegedIntents)) {
			return [
				"This cog does not specify the privileged intents it requires."
				. " It's likely that it requires at least Guild Members"
				. " or Message Content intent to function."
			];
		}
		$output = [];
		foreach ($this->requiredPrivilegedIntents as $intentName => $reason) {
			$friendlyIntentName = PRIVILEGED_INTENTS[$intentName];
			$output[] = "$friendlyIntentName - $reason";
		}
		return $output;
	}
}

function getURL(
	?bool $show_ua = null,
	?int $page = null,
	?string $filter_tag = null,
	?string $search = null,
	?SortCriteria $sort_by = null,
	?SortDirection $sort_direction = null,
) : string {
	$params = [];
	$show_ua ??= $GLOBALS['show_ua'];
	if ($show_ua) {
		$params['ua'] = '1';
	}
	$page ??= $GLOBALS['page'];
	if ($page > 1) {
		$params['p'] = strval($page);
	}
	$filter_tag ??= $GLOBALS['filter_tag'];
	if ($filter_tag) {
		$params['filter_tag'] = $filter_tag;
	}
	$search ??= $GLOBALS['search'];
	if ($search) {
		$params['search'] = $search;
	}
	$previous_sort_by = $GLOBALS['sort_by'];
	$sort_by ??= $previous_sort_by;
	if ($sort_by !== SortCriteria::Names) {
		$params['sort_by'] = $sort_by->value;
	}
	if ($sort_direction === null && $previous_sort_by !== $sort_by) {
		$sort_direction = $sort_by->getDefaultSortDirection();
	}
	$sort_direction ??= $GLOBALS['sort_direction'];
	if ($sort_direction !== $sort_by->getDefaultSortDirection()) {
		$params['sort_direction'] = $sort_direction->value;
	}
	return "/?" . http_build_query($params);
}


$per_page = 25;
$show_ua = getString($_GET, 'ua') === '1';
$search = preg_replace('/[^-a-zA-Z0-9 ]/', '', getString($_GET, 'search'));
$filter_tag = strtolower(preg_replace('/[^-a-zA-Z0-9_]/', '', getString($_GET, 'filter_tag')));
$page = intval(preg_replace('/[^0-9]/', '', getString($_GET, 'p'))) ?: 1;
$sort_by = SortCriteria::tryFrom(getString($_GET, 'sort_by') ?: '') ?? SortCriteria::Names;
$sort_direction = SortDirection::tryFrom(getString($_GET, 'sort_direction') ?: '') ?? $sort_by->getDefaultSortDirection();

$red_index_url = getenv("RED_INDEX_URL", true);
if (!$red_index_url) {
	$red_index_url = 'https://raw.githubusercontent.com/Cog-Creators/Red-Index/master/index';
}
$json = json_decode(implode(" ", file($red_index_url . '/1-min.json')), TRUE);
$cogs = [];
foreach ($json as $source => $sourceData) {
	$repo_url = explode('@', $source, 2)[0];
	try {
		$repo = Repo::fromArray($repo_url, $sourceData);
	} catch (ValueError $e) {
		error_log("Failed to parse repo " . $repo_url . ": " . $e->getMessage());
		continue;
	}
	if ($repo->category === RepoCategory::Unapproved && !$show_ua) {
		continue;
	}
	foreach($repo->cogs as $cog){
		if ($cog->hidden || $cog->disabled) {
			continue;
		}
		if ($filter_tag && !in_array($filter_tag, $cog->tags)) {
			continue;
		}
		if ($search) {
			$matched = match (true) {
				stripos($cog->name, $search) !== false,
				stripos($cog->description ?: $cog->short, $search) !== false,
				in_array(strtolower($search), $cog->tags),
					=> true,
				default => false,
			};
			if (!$matched) {
				foreach ($cog->author as $authorName) {
					if (stripos($authorName, $search) !== false) {
						$matched = true;
						break;
					}
				}
			}
			if (!$matched) {
				foreach($cog->getAllRequirements() as $req) {
					if (stripos($req, $search) !== false) {
						$matched = true;
						break;
					}
				}
			}
			if (!$matched) {
				continue;
			}
		}
		array_push($cogs, $cog);
	}
}

usort($cogs, $sort_by->getSortFunction($sort_direction));
$cog_chunks = array_chunk($cogs, $per_page);

?>

<html>
	<head>
		<title>Red Discord Bot - Cog Index</title>
		<link href="https://fonts.googleapis.com/css2?family=Merienda&family=Roboto:wght@500&family=Space+Mono&display=swap" rel="stylesheet">
		<link rel="stylesheet" type="text/css" href="assets/style.mini.css?<?= microtime(TRUE) ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
	</head>
	<body model="">
		<div class="nav top">
			<a id="logo" href="/">Red<t>Discord Bot - Cog Index</t></a>
			<a class="nav-link" href="https://docs.discord.red/en/stable/install_guides/index.html">Installation</a>
			<a class="nav-link" href="https://docs.discord.red/en/stable/index.html">Documentation</a>
			<a class="nav-link" href="https://discord.gg/red">Join Discord</a>
			<a class="nav-link" href="https://docs.discord.red/en/stable/guide_cog_creation.html">Build Your Own Cog</a>
			<a class="nav-link" href="https://cogboard.discord.red">Cogboard</a>
		</div>
		<div class="search">
			<form id="search" method="get">
				<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 16">
					<!-- Icon downloaded from https://icon-sets.iconify.design/bi/search/ -->
					<path d="M0 0h16v16H0z" fill="none" />
					<path fill="currentColor" d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0a5.5 5.5 0 0 1 11 0" />
				</svg>
				<input type="text" name="search" placeholder="Search <?= count($cogs) . ($filter_tag ? " $filter_tag" : '') ?> cogs..." value="<?= $search ?>" />
				<?php
				if ($show_ua) {
				?>
				<input type="hidden" name="ua" value="1" />
				<?php
				}
				?>
				<?php
				if ($filter_tag) {
				?>
				<input type="hidden" name="filter_tag" value="<?= $filter_tag ?>" />
				<?php
				}
				?>
				<button type="submit">
					<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 16">
						<!-- Icon downloaded from https://icon-sets.iconify.design/bi/chevron-right/ -->
						<path d="M0 0h16v16H0z" fill="none" />
						<path fill="currentColor" fill-rule="evenodd" d="M4.646 1.646a.5.5 0 0 1 .708 0l6 6a.5.5 0 0 1 0 .708l-6 6a.5.5 0 0 1-.708-.708L10.293 8L4.646 2.354a.5.5 0 0 1 0-.708" />
					</svg>
				</button>
			</form>
		</div>
		<?php if ($show_ua) { ?>
			<div class="ua-warning">The content of unapproved repositories has not been vetted by QA<br>Safety is not guaranteed. Use at your own risk</div>
		<?php } ?>
		<div class="filters">
			<box <?php if ($show_ua) { ?>href="<?= getURL(show_ua: false) ?>"<?php } else {?>show-model="uadisclaim"<?php } ?>>
				<?php if ($show_ua) { ?>
				<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 20 20">
					<!-- Icon downloaded from https://icon-sets.iconify.design/bi/check-square-fill/ -->
					<path d="M0 0h16v16H0z" fill="none" />
					<path fill="currentColor" d="M2 0a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V2a2 2 0 0 0-2-2zm10.03 4.97a.75.75 0 0 1 .011 1.05l-3.992 4.99a.75.75 0 0 1-1.08.02L4.324 8.384a.75.75 0 1 1 1.06-1.06l2.094 2.093l3.473-4.425a.75.75 0 0 1 1.08-.022z" />
				</svg>
				<?php } else { ?>
				<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 20 20">
					<!-- Icon downloaded from https://icon-sets.iconify.design/bi/square/ -->
					<path d="M0 0h16v16H0z" fill="none" />
					<path fill="currentColor" d="M14 1a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H2a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1zM2 0a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V2a2 2 0 0 0-2-2z" />
				</svg>
				<?php } ?>Include Unapproved</box>
		</div>
		<div class="list">
			<div class="model" model="uadisclaim">
				<h><svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 20">
						<!-- Icon downloaded from https://icon-sets.iconify.design/bi/exclamation-triangle/ -->
						<path d="M0 0h16v16H0z" fill="none" />
						<g fill="currentColor">
							<path d="M7.938 2.016A.13.13 0 0 1 8.002 2a.13.13 0 0 1 .063.016a.15.15 0 0 1 .054.057l6.857 11.667c.036.06.035.124.002.183a.2.2 0 0 1-.054.06a.1.1 0 0 1-.066.017H1.146a.1.1 0 0 1-.066-.017a.2.2 0 0 1-.054-.06a.18.18 0 0 1 .002-.183L7.884 2.073a.15.15 0 0 1 .054-.057m1.044-.45a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767z" />
							<path d="M7.002 12a1 1 0 1 1 2 0a1 1 0 0 1-2 0M7.1 5.995a.905.905 0 1 1 1.8 0l-.35 3.507a.552.552 0 0 1-1.1 0z" />
						</g>
					</svg>Warning: Use at your own risk!</h>
				<t>Unapproved repositories are provided by the community and have not yet been inspected for security or tested for stability. The Cog-Creators organization and Red's contributors are not responsible for any damage caused by 3rd party cogs.</t>
				<f><button hide-model="true">Nevermind</button><button class="right red" href="<?= getURL(show_ua: true) ?>">I understand and accept the risks</button></f>
			</div>
			<?php if(!isset($cog_chunks[$page - 1])){ ?>
				<div>
					<t><center>There are no cogs on this page.</center></t>
				</div>
			<?php }else{ foreach($cog_chunks[$page - 1] as $cog){ ?>
				<div>
					<h>
						<?= $cog->name ?><tag class="approval<?php if ($cog->repo->category === RepoCategory::Approved) { ?> active<?php } ?>"><?= $cog->repo->category->name ?></tag>
						<authors>
							<?php foreach($cog->author as $authorName){?><tag>@<?= $authorName ?></tag><?php }?>
						</authors>
					</h>
					<t><i><?= nl2br(htmlentities($cog->description ?: $cog->short)) ?></i></t>
					<?php if ($cog->endUserDataStatement) { ?>
						<t><svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 16">
						  <!-- Icon downloaded from https://icon-sets.iconify.design/bi/eye/ -->
						  <path d="M0 0h16v16H0z" fill="none" />
						  <g fill="currentColor">
						    <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z" />
						    <path d="M8 5.5a2.5 2.5 0 1 0 0 5a2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0a3.5 3.5 0 0 1-7 0" />
						  </g>
						</svg><?= nl2br(htmlentities($cog->endUserDataStatement)) ?></t>
					<?php } ?>
					<?php if ($cog->optionalPrivilegedIntents) { ?>
						<t><svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 16">
							<!-- Icon downloaded from https://icon-sets.iconify.design/bi/toggles/ -->
							<path d="M0 0h16v16H0z" fill="none" />
							<path fill="currentColor" d="M4.5 9a3.5 3.5 0 1 0 0 7h7a3.5 3.5 0 1 0 0-7zm7 6a2.5 2.5 0 1 1 0-5a2.5 2.5 0 0 1 0 5m-7-14a2.5 2.5 0 1 0 0 5a2.5 2.5 0 0 0 0-5m2.45 0A3.5 3.5 0 0 1 8 3.5A3.5 3.5 0 0 1 6.95 6h4.55a2.5 2.5 0 0 0 0-5zM4.5 0h7a3.5 3.5 0 1 1 0 7h-7a3.5 3.5 0 1 1 0-7" />
						</svg><b>Optional privileged intents</b><l><?= implode('</l><l>', $cog->getOptionalPrivilegedIntentLines()) ?></l></t>
					<?php } ?>
					<?php if ($cog->requiredPrivilegedIntents !== []) { ?>
						<t><svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 16">
							<!-- Icon downloaded from https://icon-sets.iconify.design/bi/toggle-on/ -->
							<path d="M0 0h16v16H0z" fill="none" />
							<path fill="currentColor" d="M5 3a5 5 0 0 0 0 10h6a5 5 0 0 0 0-10zm6 9a4 4 0 1 1 0-8a4 4 0 0 1 0 8" />
						</svg><b>Required privileged intents</b><l><?= implode('</l><l>', $cog->getRequiredPrivilegedIntentLines()) ?></l></t>
					<?php } ?>
					<?php if ($cog->permissions) { ?>
						<t><svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 16">
							<!-- Icon downloaded from https://icon-sets.iconify.design/bi/key/ -->
							<path d="M0 0h16v16H0z" fill="none" />
							<g fill="currentColor">
								<path d="M0 8a4 4 0 0 1 7.465-2H14a.5.5 0 0 1 .354.146l1.5 1.5a.5.5 0 0 1 0 .708l-1.5 1.5a.5.5 0 0 1-.708 0L13 9.207l-.646.647a.5.5 0 0 1-.708 0L11 9.207l-.646.647a.5.5 0 0 1-.708 0L9 9.207l-.646.647A.5.5 0 0 1 8 10h-.535A4 4 0 0 1 0 8m4-3a3 3 0 1 0 2.712 4.285A.5.5 0 0 1 7.163 9h.63l.853-.854a.5.5 0 0 1 .708 0l.646.647l.646-.647a.5.5 0 0 1 .708 0l.646.647l.646-.647a.5.5 0 0 1 .708 0l.646.647l.793-.793l-1-1h-6.63a.5.5 0 0 1-.451-.285A3 3 0 0 0 4 5" />
								<path d="M4 8a1 1 0 1 1-2 0a1 1 0 0 1 2 0" />
							</g>
						</svg><b>Required Permissions</b><l><?= implode(', ', $cog->permissions) ?></l></t>
					<?php } ?>
					<?php if ($cog->getAllRequirements()) { ?>
						<t><svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 20">
							<!-- Icon downloaded from https://icon-sets.iconify.design/bi/exclamation-triangle/ -->
							<path d="M0 0h16v16H0z" fill="none" />
							<g fill="currentColor">
								<path d="M7.938 2.016A.13.13 0 0 1 8.002 2a.13.13 0 0 1 .063.016a.15.15 0 0 1 .054.057l6.857 11.667c.036.06.035.124.002.183a.2.2 0 0 1-.054.06a.1.1 0 0 1-.066.017H1.146a.1.1 0 0 1-.066-.017a.2.2 0 0 1-.054-.06a.18.18 0 0 1 .002-.183L7.884 2.073a.15.15 0 0 1 .054-.057m1.044-.45a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767z" />
								<path d="M7.002 12a1 1 0 1 1 2 0a1 1 0 0 1-2 0M7.1 5.995a.905.905 0 1 1 1.8 0l-.35 3.507a.552.552 0 0 1-1.1 0z" />
							</g>
						</svg><b>Bot Version and Packages Used</b><l><?= implode('</l><l>', $cog->getAllRequirements()) ?></l></t>
					<?php } ?>

					<t><svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 19">
						<!-- Icon downloaded from https://icon-sets.iconify.design/bi/keyboard-fill/ -->
						<path d="M0 0h16v16H0z" fill="none" />
						<path fill="currentColor" d="M0 6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2zm13 .25v.5c0 .138.112.25.25.25h.5a.25.25 0 0 0 .25-.25v-.5a.25.25 0 0 0-.25-.25h-.5a.25.25 0 0 0-.25.25M2.25 8a.25.25 0 0 0-.25.25v.5c0 .138.112.25.25.25h.5A.25.25 0 0 0 3 8.75v-.5A.25.25 0 0 0 2.75 8zM4 8.25v.5c0 .138.112.25.25.25h.5A.25.25 0 0 0 5 8.75v-.5A.25.25 0 0 0 4.75 8h-.5a.25.25 0 0 0-.25.25M6.25 8a.25.25 0 0 0-.25.25v.5c0 .138.112.25.25.25h.5A.25.25 0 0 0 7 8.75v-.5A.25.25 0 0 0 6.75 8zM8 8.25v.5c0 .138.112.25.25.25h.5A.25.25 0 0 0 9 8.75v-.5A.25.25 0 0 0 8.75 8h-.5a.25.25 0 0 0-.25.25M13.25 8a.25.25 0 0 0-.25.25v.5c0 .138.112.25.25.25h.5a.25.25 0 0 0 .25-.25v-.5a.25.25 0 0 0-.25-.25zm0 2a.25.25 0 0 0-.25.25v.5c0 .138.112.25.25.25h.5a.25.25 0 0 0 .25-.25v-.5a.25.25 0 0 0-.25-.25zm-3-2a.25.25 0 0 0-.25.25v.5c0 .138.112.25.25.25h1.5a.25.25 0 0 0 .25-.25v-.5a.25.25 0 0 0-.25-.25zm.75 2.25v.5c0 .138.112.25.25.25h.5a.25.25 0 0 0 .25-.25v-.5a.25.25 0 0 0-.25-.25h-.5a.25.25 0 0 0-.25.25M11.25 6a.25.25 0 0 0-.25.25v.5c0 .138.112.25.25.25h.5a.25.25 0 0 0 .25-.25v-.5a.25.25 0 0 0-.25-.25zM9 6.25v.5c0 .138.112.25.25.25h.5a.25.25 0 0 0 .25-.25v-.5A.25.25 0 0 0 9.75 6h-.5a.25.25 0 0 0-.25.25M7.25 6a.25.25 0 0 0-.25.25v.5c0 .138.112.25.25.25h.5A.25.25 0 0 0 8 6.75v-.5A.25.25 0 0 0 7.75 6zM5 6.25v.5c0 .138.112.25.25.25h.5A.25.25 0 0 0 6 6.75v-.5A.25.25 0 0 0 5.75 6h-.5a.25.25 0 0 0-.25.25M2.25 6a.25.25 0 0 0-.25.25v.5c0 .138.112.25.25.25h1.5A.25.25 0 0 0 4 6.75v-.5A.25.25 0 0 0 3.75 6zM2 10.25v.5c0 .138.112.25.25.25h.5a.25.25 0 0 0 .25-.25v-.5a.25.25 0 0 0-.25-.25h-.5a.25.25 0 0 0-.25.25M4.25 10a.25.25 0 0 0-.25.25v.5c0 .138.112.25.25.25h5.5a.25.25 0 0 0 .25-.25v-.5a.25.25 0 0 0-.25-.25z" />
					</svg><b>Installation commands</b><l>repo add <?= strtolower($cog->repo->name) ?> <?= $cog->repo->url ?> <?= $cog->repo->branch ?></l><l>cog install <?= strtolower($cog->repo->name) ?> <?= $cog->name ?></l></t>
					<f><?php sort($cog->tags);foreach($cog->tags as $tag){?><tag href="<?= getURL(page: 1, filter_tag: $tag) ?>"><?= $tag ?></tag><?php }?><a class="src-link" href="<?= $cog->repo->url ?>">View Repository</a></f>
				</div>
			<?php }} ?>
		</div>
		<div class="nav bottom">
			<a class="left <?php if ($page <= 1) { ?>hidden<?php } ?>" href="<?= getURL(page: $page - 1) ?>">
				<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 16">
					<!-- Icon downloaded from https://icon-sets.iconify.design/bi/arrow-left/ -->
					<path d="M0 0h16v16H0z" fill="none" />
					<path fill="currentColor" fill-rule="evenodd" d="M15 8a.5.5 0 0 0-.5-.5H2.707l3.147-3.146a.5.5 0 1 0-.708-.708l-4 4a.5.5 0 0 0 0 .708l4 4a.5.5 0 0 0 .708-.708L2.707 8.5H14.5A.5.5 0 0 0 15 8" />
				</svg>
				Previous
			</a>
			<?php if (count($cog_chunks) >= 1) { ?>
  <page>Page <?= $page ?> of <?= count($cog_chunks) ?></page>
<?php } ?>

			<a class="right <?php if (count($cog_chunks) <= $page) { ?>hidden<?php } ?>" href="<?= getURL(page: $page + 1) ?>">
				Next
				<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 16 16">
					<!-- Icon downloaded from https://icon-sets.iconify.design/bi/arrow-right/ -->
					<path d="M0 0h16v16H0z" fill="none" />
					<path fill="currentColor" fill-rule="evenodd" d="M1 8a.5.5 0 0 1 .5-.5h11.793l-3.147-3.146a.5.5 0 0 1 .708-.708l4 4a.5.5 0 0 1 0 .708l-4 4a.5.5 0 0 1-.708-.708L13.293 8.5H1.5A.5.5 0 0 1 1 8" />
				</svg>
			</a>
		</div>
		<a href="https://github.com/Cog-Creators/Cog-Browser"><img style="position: absolute; top: 0; right: 0; border: 0;" src="https://github.blog/wp-content/uploads/2008/12/forkme_right_darkblue_121621.png?resize=149%2C149" class="attachment-full size-full" alt="Fork me on GitHub"></a>
		<script>
			document.addEventListener('click', (event) => {
				let match;
				match = event.target.closest('[href]');
				if (match) {
					match.classList.add('loading');
					window.location.href = match.getAttribute('href');
				}
				match = event.target.closest('[show-model]');
				if (match) {
					document.body.setAttribute('model', match.getAttribute('show-model'));
				}
				match = event.target.closest('[hide-model]');
				if (match) {
					document.body.setAttribute('model', '');
				}
			});
		</script>
		<!-- Cloudflare Web Analytics --><script defer src='https://static.cloudflareinsights.com/beacon.min.js' data-cf-beacon='{"token": "42ef8cfa260844718cbcd6eaedd5fb88"}'></script><!-- End Cloudflare Web Analytics -->
	</body>
</html>
