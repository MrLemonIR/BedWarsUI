<?php
declare(strict_types=1);
namespace MrLemonIR\BedWarsUI\arena;
use MrLemonIR\BedWarsUI\BedWarsPlugin;
use MrLemonIR\BedWarsUI\entity\IronGolem;
use MrLemonIR\BedWarsUI\entity\Minion;
use MrLemonIR\BedWarsUI\entity\Silverfish;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\entity\Location;
use pocketmine\entity\object\PrimedTNT;
use pocketmine\item\Armor;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\VanillaEnchantments;
use pocketmine\item\Item;
use pocketmine\item\Sword;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\world\Position;
use pocketmine\world\World;
final class Arena{
	use ArenaFlowTrait;
	use ArenaKitTrait;
	public const STATE_WAITING = 'waiting';
	public const STATE_STARTING = 'starting';
	public const STATE_RUNNING = 'running';
	public const STATE_SUDDEN = 'sudden';
	public const STATE_ENDING = 'ending';
	public const MODE_SOLO = 'solo';
	public const MODE_DOUBLES = 'doubles';
	public const MODE_SQUADS = 'squads';
	private const DEFAULT_COLORS = ['red', 'blue', 'green', 'yellow', 'aqua', 'white', 'pink', 'purple'];
	private BedWarsPlugin $plugin;
	private string $worldName;
	private bool $enabled = false;
	private string $mode = self::MODE_SOLO;
	private int $minPlayers = 2;
	private int $countdownSetting = 30;
	private int $respawnSeconds = 5;
	private int $gameDuration = 600;
	private int $suddenDuration = 300;
	private float $voidY = 0.0;
	private int $buildMinY = 0;
	private int $buildMaxY = 128;
	private ?Location $lobby = null;
	private array $teams = [];
	private array $generatorTemplates = [];
	private string $state = self::STATE_WAITING;
	private int $countdown = 0;
	private int $elapsed = 0;
	private int $suddenElapsed = 0;
	private int $endingTimer = 0;
	private ?string $winnerTeamId = null;
	private array $players = [];
	private array $spectators = [];
	private array $respawn = [];
	private array $protectedUntil = [];
	private array $generators = [];
	private array $placedBlocks = [];
	private array $minions = [];
	public function __construct(BedWarsPlugin $plugin, private string $name, array $data = []){
		$this->plugin = $plugin;
		$defaultWorld = $plugin->getServer()->getWorldManager()->getDefaultWorld();
		$this->worldName = is_string($data['world'] ?? null) ? $data['world'] : ($defaultWorld !== null ? $defaultWorld->getFolderName() : '');
		$this->enabled = (bool) ($data['enabled'] ?? false);
		$mode = $data['mode'] ?? self::MODE_SOLO;
		$this->mode = in_array($mode, self::modes(), true) ? (string) $mode : self::MODE_SOLO;
		$this->minPlayers = max(2, (int) ($data['min-players'] ?? 2));
		$this->countdownSetting = max(5, (int) ($data['countdown'] ?? (int) $plugin->getConfig()->getNested('game.default-countdown', 30)));
		$this->respawnSeconds = max(1, (int) ($data['respawn'] ?? (int) $plugin->getConfig()->getNested('game.default-respawn', 5)));
		$this->gameDuration = max(30, (int) ($data['game-duration'] ?? (int) $plugin->getConfig()->getNested('game.default-game-duration', 600)));
		$this->suddenDuration = max(30, (int) ($data['sudden-death'] ?? (int) $plugin->getConfig()->getNested('game.default-sudden-death', 300)));
		$this->voidY = (float) ($data['void-y'] ?? 0);
		$this->buildMinY = (int) ($data['build-min-y'] ?? 0);
		$this->buildMaxY = max($this->buildMinY + 1, (int) ($data['build-max-y'] ?? 128));
		if(is_array($data['lobby'] ?? null)){
			$this->lobby = self::decodeLocation($plugin, $data['lobby']);
		}
		if(is_array($data['teams'] ?? null)){
			foreach($data['teams'] as $key => $teamData){
				if(is_array($teamData)){
					if(!isset($teamData['id'])){
						$teamData['id'] = (string) $key;
					}
					$team = Team::fromArray($teamData, $this);
					$this->teams[$team->id] = $team;
				}
			}
		}
		if(count($this->teams) === 0){
			$this->setTeamCount(4);
		}
		if(is_array($data['generators'] ?? null)){
			foreach($data['generators'] as $genData){
				if(is_array($genData)){
					$gen = Generator::fromArray($genData);
					if($gen !== null){
						$this->generatorTemplates[] = $gen;
					}
				}
			}
		}
	}
	public static function modes() : array{
		return [self::MODE_SOLO, self::MODE_DOUBLES, self::MODE_SQUADS];
	}
	public static function teamSizeForMode(string $mode) : int{
		return match($mode){
			self::MODE_DOUBLES => 2,
			self::MODE_SQUADS => 4,
			default => 1,
		};
	}
	public static function encodeLocation(Location $location) : array{
		return [
			'x' => $location->getX(),
			'y' => $location->getY(),
			'z' => $location->getZ(),
			'yaw' => $location->yaw,
			'pitch' => $location->pitch,
			'world' => $location->getWorld()->getFolderName(),
		];
	}
	public static function encodeVector(Vector3 $vector) : array{
		return [
			'x' => $vector->getFloorX(),
			'y' => $vector->getFloorY(),
			'z' => $vector->getFloorZ(),
		];
	}
	public static function decodeLocation(PluginBase $plugin, array $data) : ?Location{
		$worldName = $data['world'] ?? null;
		$world = is_string($worldName) ? $plugin->getServer()->getWorldManager()->getWorldByName($worldName) : null;
		if($world === null){
			return null;
		}
		return new Location(
			(float) ($data['x'] ?? 0),
			(float) ($data['y'] ?? 64),
			(float) ($data['z'] ?? 0),
			$world,
			(float) ($data['yaw'] ?? 0),
			(float) ($data['pitch'] ?? 0)
		);
	}
	public static function decodeVector(array $data) : ?Vector3{
		if(!isset($data['x'], $data['y'], $data['z'])){
			return null;
		}
		return new Vector3((int) $data['x'], (int) $data['y'], (int) $data['z']);
	}
	public function toArray() : array{
		$teams = [];
		foreach($this->teams as $team){
			$teams[$team->id] = $team->toArray();
		}
		$generators = [];
		foreach($this->generatorTemplates as $generator){
			$generators[] = $generator->toArray();
		}
		return [
			'world' => $this->worldName,
			'enabled' => $this->enabled,
			'mode' => $this->mode,
			'min-players' => $this->minPlayers,
			'countdown' => $this->countdownSetting,
			'respawn' => $this->respawnSeconds,
			'game-duration' => $this->gameDuration,
			'sudden-death' => $this->suddenDuration,
			'void-y' => $this->voidY,
			'build-min-y' => $this->buildMinY,
			'build-max-y' => $this->buildMaxY,
			'lobby' => $this->lobby === null ? null : self::encodeLocation($this->lobby),
			'teams' => $teams,
			'generators' => $generators,
		];
	}
	public function getPlugin() : BedWarsPlugin{
		return $this->plugin;
	}
	public function getName() : string{
		return $this->name;
	}
	public function getWorldName() : string{
		return $this->worldName;
	}
	public function getWorld() : ?World{
		return $this->plugin->getServer()->getWorldManager()->getWorldByName($this->worldName);
	}
	public function isEnabled() : bool{
		return $this->enabled;
	}
	public function setEnabled(bool $enabled) : void{
		$this->enabled = $enabled;
	}
	public function getMode() : string{
		return $this->mode;
	}
	public function setMode(string $mode) : void{
		if(in_array($mode, self::modes(), true)){
			$this->mode = $mode;
		}
	}
	public function getTeamSize() : int{
		return self::teamSizeForMode($this->mode);
	}
	public function getMaxPlayers() : int{
		return count($this->teams) * $this->getTeamSize();
	}
	public function getMinPlayers() : int{
		return min($this->minPlayers, max(2, $this->getMaxPlayers()));
	}
	public function setMinPlayers(int $min) : void{
		$this->minPlayers = max(2, $min);
	}
	public function getCountdownSetting() : int{
		return $this->countdownSetting;
	}
	public function setCountdownSetting(int $seconds) : void{
		$this->countdownSetting = max(5, $seconds);
	}
	public function getRespawnSeconds() : int{
		return $this->respawnSeconds;
	}
	public function setRespawnSeconds(int $seconds) : void{
		$this->respawnSeconds = max(1, $seconds);
	}
	public function getGameDuration() : int{
		return $this->gameDuration;
	}
	public function setGameDuration(int $seconds) : void{
		$this->gameDuration = max(30, $seconds);
	}
	public function getSuddenDuration() : int{
		return $this->suddenDuration;
	}
	public function setSuddenDuration(int $seconds) : void{
		$this->suddenDuration = max(30, $seconds);
	}
	public function getVoidY() : float{
		return $this->voidY;
	}
	public function setVoidY(float $y) : void{
		$this->voidY = $y;
	}
	public function getBuildMinY() : int{
		return $this->buildMinY;
	}
	public function getBuildMaxY() : int{
		return $this->buildMaxY;
	}
	public function setBuildLimits(int $minY, int $maxY) : void{
		$this->buildMinY = $minY;
		$this->buildMaxY = max($minY + 1, $maxY);
	}
	public function getLobby() : ?Location{
		return $this->lobby;
	}
	public function setLobby(Location $lobby) : void{
		$this->lobby = $lobby;
		$this->worldName = $lobby->getWorld()->getFolderName();
	}
	public function getTeams() : array{
		return $this->teams;
	}
	public function getTeamById(string $id) : ?Team{
		return $this->teams[$id] ?? null;
	}
	public function setTeamCount(int $count) : void{
		$count = max(2, min(8, $count));
		$existing = array_values($this->teams);
		$new = [];
		for($i = 0; $i < $count; $i++){
			if(isset($existing[$i])){
				$team = $existing[$i];
				$new[$team->id] = $team;
			} else {
				$id = 't' . ($i + 1);
				$new[$id] = new Team($id, 'Team ' . ($i + 1), self::DEFAULT_COLORS[$i]);
			}
		}
		$this->teams = $new;
		$this->minPlayers = min($this->minPlayers, max(2, $this->getMaxPlayers()));
	}
	public function setTeamSpawn(string $teamId, Location $location) : bool{
		if(!isset($this->teams[$teamId])){
			return false;
		}
		$this->teams[$teamId]->spawn = $location;
		return true;
	}
	public function setTeamBed(string $teamId, Vector3 $position) : bool{
		if(!isset($this->teams[$teamId])){
			return false;
		}
		$world = $this->getWorld();
		if($world === null){
			return false;
		}
		$this->teams[$teamId]->bed = new Vector3($position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
		$this->placeBed($this->teams[$teamId]);
		return true;
	}
	public function setTeamForge(string $teamId, Location $location) : bool{
		if(!isset($this->teams[$teamId])){
			return false;
		}
		$this->teams[$teamId]->forge = $location;
		$this->generatorTemplates = array_values(array_filter(
			$this->generatorTemplates,
			static fn(Generator $gen) => $gen->getTeamId() !== $teamId
		));
		$this->generatorTemplates[] = new Generator(Generator::TYPE_IRON, 1, new Vector3($location->getFloorX(), $location->getFloorY(), $location->getFloorZ()), $teamId);
		return true;
	}
	public function getGeneratorTemplates() : array{
		return $this->generatorTemplates;
	}
	public function addGeneratorTemplate(Generator $generator) : void{
		$this->generatorTemplates[] = $generator;
	}
	public function removeGeneratorTemplate(int $index) : bool{
		if(!isset($this->generatorTemplates[$index])){
			return false;
		}
		unset($this->generatorTemplates[$index]);
		$this->generatorTemplates = array_values($this->generatorTemplates);
		return true;
	}
	public function getState() : string{
		return $this->state;
	}
	public function isWaiting() : bool{
		return $this->state === self::STATE_WAITING || $this->state === self::STATE_STARTING;
	}
	public function isRunning() : bool{
		return $this->state === self::STATE_RUNNING || $this->state === self::STATE_SUDDEN;
	}
	public function getParticipantNames() : array{
		return array_keys($this->players);
	}
	public function getPlayerCount() : int{
		return count($this->players);
	}
	public function getSpectatorCount() : int{
		return count($this->spectators);
	}
	public function getPlayerTeamId(Player $player) : ?string{
		return $this->players[strtolower($player->getName())] ?? null;
	}
	public function getPlayerTeam(Player $player) : ?Team{
		$id = $this->getPlayerTeamId($player);
		return $id === null ? null : ($this->teams[$id] ?? null);
	}
	public function isParticipating(Player $player) : bool{
		return isset($this->players[strtolower($player->getName())]);
	}
	public function isSpectator(Player $player) : bool{
		return isset($this->spectators[strtolower($player->getName())]);
	}
	public function isInArena(Player $player) : bool{
		$name = strtolower($player->getName());
		return isset($this->players[$name]) || isset($this->spectators[$name]);
	}
	public function getWinnerTeamId() : ?string{
		return $this->winnerTeamId;
	}
	public function getCountdown() : int{
		return $this->countdown;
	}
	private function pickTeam() : ?Team{
		$teamSize = $this->getTeamSize();
		$candidates = [];
		foreach($this->teams as $team){
			if(count($team->members) < $teamSize){
				$candidates[] = $team;
			}
		}
		if(count($candidates) === 0){
			return null;
		}
		$min = $teamSize;
		foreach($candidates as $team){
			$min = min($min, count($team->members));
		}
		$best = [];
		foreach($candidates as $team){
			if(count($team->members) === $min){
				$best[] = $team;
			}
		}
		return $best[array_rand($best)];
	}
	public function join(Player $player) : string{
		$name = strtolower($player->getName());
		if($this->isInArena($player)){
			return 'game.already-in-arena';
		}
		if(!$this->enabled){
			return 'game.arena-disabled';
		}
		if(!$this->isWaiting()){
			return 'game.arena-not-waiting';
		}
		if($this->getWorld() === null || $this->lobby === null){
			return 'game.arena-not-ready';
		}
		if(count($this->players) >= $this->getMaxPlayers()){
			return 'game.arena-full';
		}
		$team = $this->pickTeam();
		if($team === null){
			return 'game.arena-full';
		}
		$this->players[$name] = $team->id;
		$team->members[$name] = true;
		$player->setGamemode(GameMode::ADVENTURE());
		$this->resetPlayer($player);
		$player->teleport($this->lobby);
		$this->broadcast('game.joined', [
			'player' => $player->getName(),
			'team' => $team->name,
			'arena' => $this->name,
			'current' => count($this->players),
			'max' => $this->getMaxPlayers(),
		]);
		$this->plugin->getMsg()->send($player, 'game.team-assigned', ['team' => $team->name]);
		$this->checkCountdownStart();
		return '';
	}
	public function leave(Player $player, bool $quit = false) : void{
		$name = strtolower($player->getName());
		$teamId = $this->players[$name] ?? null;
		$wasSpectator = isset($this->spectators[$name]);
		if($teamId === null && !$wasSpectator){
			return;
		}
		$wasRunning = $this->isRunning();
		$team = $teamId !== null ? ($this->teams[$teamId] ?? null) : null;
		unset($this->players[$name], $this->spectators[$name], $this->respawn[$name], $this->protectedUntil[$name]);
		if($team !== null){
			unset($team->members[$name]);
		}
		if(!$quit){
			$this->plugin->getMsg()->send($player, 'game.left', ['arena' => $this->name]);
			$this->resetPlayer($player);
			$player->setGamemode(GameMode::SURVIVAL());
			$spawn = $this->getFallbackSpawn();
			if($spawn !== null){
				$player->teleport($spawn);
			}
		}
		if($this->isWaiting()){
			if(!$quit){
				$this->broadcast('game.player-left', ['player' => $player->getName(), 'current' => count($this->players), 'max' => $this->getMaxPlayers()]);
			}
			if($this->state === self::STATE_STARTING && count($this->players) < $this->getMinPlayers()){
				$this->state = self::STATE_WAITING;
				$this->countdown = 0;
				$this->broadcast('game.cancelled');
			}
			return;
		}
		if($wasRunning){
			$this->broadcast('game.player-left-game', ['player' => $player->getName()]);
			if($team !== null && count($team->members) === 0){
				$this->broadcast('game.team-eliminated', ['team' => $team->name]);
			}
			$this->checkWinner();
		}
	}
	private function getFallbackSpawn() : ?Position{
		$world = $this->plugin->getServer()->getWorldManager()->getDefaultWorld();
		if($world === null){
			return null;
		}
		return $world->getSafeSpawn();
	}
	private function checkCountdownStart() : void{
		if($this->state === self::STATE_WAITING && count($this->players) >= $this->getMinPlayers()){
			$this->state = self::STATE_STARTING;
			$this->countdown = $this->countdownSetting;
			$this->broadcast('game.countdown-started', ['seconds' => $this->countdown]);
		}
		if($this->state === self::STATE_STARTING && count($this->players) >= $this->getMaxPlayers() && $this->countdown > 10){
			$this->countdown = 10;
		}
	}
	public function startGame(bool $force = false) : bool{
		if(!$this->isWaiting()){
			return false;
		}
		if(!$force && count($this->players) < $this->getMinPlayers()){
			return false;
		}
		if($this->getWorld() === null || $this->lobby === null || count($this->players) === 0){
			return false;
		}
		$this->state = self::STATE_RUNNING;
		$this->countdown = 0;
		$this->elapsed = 0;
		$this->suddenElapsed = 0;
		$this->winnerTeamId = null;
		$this->placedBlocks = [];
		$this->respawn = [];
		$this->protectedUntil = [];
		$this->generators = [];
		$this->minions = [];
		$this->spectators = [];
		foreach($this->teams as $team){
			$team->bedAlive = true;
			if($team->bed !== null){
				$this->placeBed($team);
			}
		}
		foreach($this->generatorTemplates as $template){
			$teamId = $template->getTeamId();
			if($teamId !== null){
				$team = $this->teams[$teamId] ?? null;
				if($team === null){
					continue;
				}
				$gen = $template->cloneGenerator();
				$gen->setTier(max(1, min(3, 1 + $team->forgeLevel)));
				$this->generators[] = ['gen' => $gen, 'timer' => 0.0];
			} else {
				$this->generators[] = ['gen' => $template->cloneGenerator(), 'timer' => 0.0];
			}
		}
		$this->broadcast('game.started', ['arena' => $this->name]);
		foreach(array_keys($this->players) as $name){
			$player = $this->plugin->getServer()->getPlayerExact($name);
			if($player === null){
				continue;
			}
			$team = $this->getPlayerTeam($player);
			if($team === null){
				continue;
			}
			$this->resetPlayer($player);
			$player->setGamemode(GameMode::SURVIVAL());
			$spawn = $team->spawn ?? $this->lobby;
			if($spawn !== null){
				$player->teleport($spawn);
			}
			$this->giveKit($player);
			$this->protect($player);
			$this->plugin->getMsg()->send($player, 'game.team-assigned', ['team' => $team->name]);
			$player->sendTitle(
				$this->plugin->getMsg()->text($player, 'title.game-start'),
				$this->plugin->getMsg()->text($player, 'title.game-start-sub')
			);
		}
		return true;
	}
}
