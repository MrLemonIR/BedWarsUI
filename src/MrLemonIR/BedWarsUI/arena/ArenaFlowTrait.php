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
trait ArenaFlowTrait{
	public function forceStop() : void{
		if($this->state === self::STATE_WAITING){
			return;
		}
		$this->broadcast('game.force-stopped');
		$this->resetGame();
	}
	private function resetGame() : void{
		$names = array_unique(array_merge(array_keys($this->players), array_keys($this->spectators)));
		foreach($names as $name){
			$player = $this->plugin->getServer()->getPlayerExact($name);
			if($player === null){
				continue;
			}
			$this->resetPlayer($player);
			$player->setGamemode(GameMode::ADVENTURE());
			if($this->lobby !== null){
				$player->teleport($this->lobby);
			}
		}
		foreach($this->minions as $minion){
			if(!$minion->isClosed()){
				$minion->close();
			}
		}
		$this->minions = [];
		$this->players = [];
		$this->spectators = [];
		$this->respawn = [];
		$this->protectedUntil = [];
		$this->generators = [];
		$this->placedBlocks = [];
		$this->elapsed = 0;
		$this->suddenElapsed = 0;
		$this->countdown = 0;
		$this->winnerTeamId = null;
		$this->state = self::STATE_WAITING;
		foreach($this->teams as $team){
			$team->resetRuntime();
			if($team->bed !== null){
				$this->placeBed($team);
			}
		}
	}
	public function shutdown() : void{
		if($this->state !== self::STATE_WAITING){
			$this->resetGame();
		}
	}
	public function tick() : void{
		switch($this->state){
			case self::STATE_STARTING:
				$this->tickStarting();
				break;
			case self::STATE_RUNNING:
			case self::STATE_SUDDEN:
				$this->tickRunning();
				break;
			case self::STATE_ENDING:
				$this->endingTimer--;
				if($this->endingTimer <= 0){
					$this->resetGame();
				}
				break;
		}
	}
	private function tickStarting() : void{
		if(count($this->players) < $this->getMinPlayers()){
			$this->state = self::STATE_WAITING;
			$this->countdown = 0;
			$this->broadcast('game.cancelled');
			return;
		}
		$this->countdown--;
		if($this->countdown <= 0){
			$this->startGame(true);
			return;
		}
		if($this->countdown <= 5 || $this->countdown % 15 === 0){
			$this->broadcast('game.countdown', ['seconds' => $this->countdown]);
			foreach($this->getOnlineParticipants() as $player){
				$player->sendTitle((string) $this->countdown, $this->plugin->getMsg()->text($player, 'title.starting'));
			}
		}
	}
	private function tickRunning() : void{
		if($this->state === self::STATE_RUNNING){
			$this->elapsed++;
			if($this->elapsed >= $this->gameDuration){
				$this->enterSuddenDeath();
				return;
			}
			$remaining = $this->gameDuration - $this->elapsed;
			if($remaining <= 10 || $this->elapsed % 60 === 0){
				$this->broadcast('game.time-left', ['seconds' => $remaining]);
			}
		} else {
			$this->suddenElapsed++;
			if($this->suddenElapsed >= $this->suddenDuration){
				$this->endGame(null);
				return;
			}
			$remaining = $this->suddenDuration - $this->suddenElapsed;
			if($remaining <= 10 || $this->suddenElapsed % 30 === 0){
				$this->broadcast('game.sudden-time-left', ['seconds' => $remaining]);
			}
		}
		$this->tickGenerators();
		$this->tickRespawns();
		$this->tickMinions();
		$this->tickTraps();
		$this->checkWinner();
	}
	private function tickGenerators() : void{
		$world = $this->getWorld();
		if($world === null){
			return;
		}
		$timings = $this->plugin->getConfig()->get('generators', []);
		if(!is_array($timings)){
			$timings = [];
		}
		foreach($this->generators as $index => $entry){
			$generator = $entry['gen'];
			$timer = $entry['timer'] + 1.0;
			$interval = $generator->getInterval($timings);
			if($timer >= $interval){
				$timer -= $interval;
				$pos = $generator->getPosition();
				$dropPos = new Position($pos->getFloorX() + 0.5, $pos->getFloorY() + 0.5, $pos->getFloorZ() + 0.5, $world);
				$world->dropItem($dropPos, $generator->getItem());
			}
			$this->generators[$index]['timer'] = $timer;
		}
	}
	private function tickRespawns() : void{
		foreach($this->respawn as $name => $seconds){
			$seconds--;
			$player = $this->plugin->getServer()->getPlayerExact($name);
			if($seconds <= 0){
				unset($this->respawn[$name]);
				if($player !== null && isset($this->players[$name]) && $this->isRunning()){
					$this->respawnPlayer($player);
				}
				continue;
			}
			$this->respawn[$name] = $seconds;
			if($player !== null){
				$player->sendTip($this->plugin->getMsg()->text($player, 'game.respawn-in', ['seconds' => $seconds]));
			}
		}
	}
	private function tickTraps() : void{
		foreach($this->teams as $team){
			if(!$team->trap || !$team->bedAlive || $team->bed === null){
				continue;
			}
			$bed = $team->bed;
			$triggered = false;
			foreach($this->players as $name => $teamId){
				if($teamId === $team->id){
					continue;
				}
				$player = $this->plugin->getServer()->getPlayerExact($name);
				if($player === null){
					continue;
				}
				$pos = $player->getPosition();
				if($pos->getWorld()->getFolderName() !== $this->worldName){
					continue;
				}
				if(abs($pos->getFloorX() - $bed->getFloorX()) <= 5 && abs($pos->getFloorZ() - $bed->getFloorZ()) <= 5 && abs($pos->getFloorY() - $bed->getFloorY()) <= 4){
					$player->getEffects()->add(new EffectInstance(VanillaEffects::SLOWNESS(), 8 * 20, 1));
					$this->plugin->getMsg()->send($player, 'trap.triggered-victim', ['team' => $team->name]);
					$triggered = true;
				}
			}
			if($triggered){
				$team->trap = false;
				foreach(array_keys($team->members) as $memberName){
					$member = $this->plugin->getServer()->getPlayerExact($memberName);
					if($member !== null){
						$this->plugin->getMsg()->send($member, 'trap.triggered');
						$member->sendMessage($this->plugin->getMsg()->text($member, 'trap.triggered'));
					}
				}
			}
		}
	}
	private function tickMinions() : void{
		foreach($this->minions as $index => $minion){
			if($minion->isClosed() || !$minion->isAlive()){
				unset($this->minions[$index]);
				continue;
			}
			$minion->tickMinion($this);
			if($minion->getAgeSeconds() >= $minion->getLifeSeconds()){
				$minion->close();
				unset($this->minions[$index]);
			}
		}
		$this->minions = array_values($this->minions);
	}
	private function enterSuddenDeath() : void{
		$this->state = self::STATE_SUDDEN;
		$this->suddenElapsed = 0;
		foreach($this->teams as $team){
			if($team->bedAlive){
				$team->bedAlive = false;
				$this->destroyBedBlock($team);
			}
		}
		$this->broadcast('game.sudden-death');
		foreach($this->getOnlineParticipants() as $player){
			$player->sendTitle(
				$this->plugin->getMsg()->text($player, 'title.sudden-death'),
				$this->plugin->getMsg()->text($player, 'title.sudden-death-sub')
			);
		}
	}
	private function checkWinner() : void{
		if(!$this->isRunning()){
			return;
		}
		$aliveTeams = [];
		foreach($this->teams as $team){
			foreach(array_keys($team->members) as $memberName){
				if(isset($this->players[$memberName])){
					$aliveTeams[$team->id] = $team;
					break;
				}
			}
		}
		if(count($aliveTeams) <= 1){
			$winnerId = count($aliveTeams) === 1 ? (string) array_key_first($aliveTeams) : null;
			$this->endGame($winnerId);
		}
	}
	public function endGame(?string $winnerTeamId) : void{
		if($this->state === self::STATE_ENDING || $this->state === self::STATE_WAITING){
			return;
		}
		$this->winnerTeamId = $winnerTeamId;
		$this->state = self::STATE_ENDING;
		$this->endingTimer = max(1, (int) $this->plugin->getConfig()->getNested('game.end-delay', 10));
		$winnerTeam = $winnerTeamId !== null ? ($this->teams[$winnerTeamId] ?? null) : null;
		if($winnerTeam !== null){
			$this->broadcast('game.won', ['team' => $winnerTeam->name, 'arena' => $this->name]);
		} else {
			$this->broadcast('game.draw');
		}
		$names = array_unique(array_merge(array_keys($this->players), array_keys($this->spectators)));
		foreach($names as $name){
			$player = $this->plugin->getServer()->getPlayerExact($name);
			if($player === null){
				continue;
			}
			$isWinner = $winnerTeam !== null && ($this->players[$name] ?? null) === $winnerTeam->id;
			if($isWinner){
				$this->plugin->getStats()->addWin($player->getName());
				$this->plugin->getStats()->addXp($player->getName(), 100);
				$this->plugin->getMsg()->send($player, 'game.you-won');
				$player->sendTitle(
					$this->plugin->getMsg()->text($player, 'title.victory'),
					$this->plugin->getMsg()->text($player, 'title.victory-sub')
				);
			} else {
				if(isset($this->players[$name])){
					$this->plugin->getStats()->addLoss($player->getName());
				}
				$this->plugin->getMsg()->send($player, $winnerTeam !== null ? 'game.you-lost' : 'game.you-draw');
				$player->sendTitle(
					$this->plugin->getMsg()->text($player, 'title.defeat'),
					$this->plugin->getMsg()->text($player, 'title.defeat-sub')
				);
			}
			if($this->lobby !== null){
				$player->teleport($this->lobby);
			}
		}
		foreach($this->minions as $minion){
			if(!$minion->isClosed()){
				$minion->close();
			}
		}
		$this->minions = [];
		$this->generators = [];
		$this->respawn = [];
		$this->plugin->getStats()->save();
	}
	public function handleDeath(Player $victim, ?Player $killer) : void{
		$name = strtolower($victim->getName());
		if(!isset($this->players[$name]) || !$this->isRunning()){
			return;
		}
		$teamId = $this->players[$name];
		$team = $this->teams[$teamId] ?? null;
		$final = $team === null || !$team->bedAlive;
		unset($this->respawn[$name], $this->protectedUntil[$name]);
		$victim->getInventory()->clearAll();
		$victim->getArmorInventory()->clearAll();
		$victim->getEffects()->clear();
		if($killer !== null && !$killer->isClosed() && strtolower($killer->getName()) !== $name){
			$killerName = strtolower($killer->getName());
			if(isset($this->players[$killerName]) && $this->players[$killerName] !== $teamId){
				$this->plugin->getStats()->addKill($killer->getName());
				$this->plugin->getStats()->addXp($killer->getName(), 10);
				if($final){
					$this->plugin->getStats()->addFinalKill($killer->getName());
					$this->plugin->getStats()->addXp($killer->getName(), 20);
				}
				$this->broadcast($final ? 'game.final-kill' : 'game.kill', [
					'killer' => $killer->getName(),
					'victim' => $victim->getName(),
				]);
			}
		} else {
			$this->broadcast('game.death', ['victim' => $victim->getName()]);
		}
		if($final){
			unset($this->players[$name]);
			$this->spectators[$name] = true;
			if($team !== null){
				unset($team->members[$name]);
			}
			$this->plugin->getMsg()->send($victim, 'game.eliminated');
			if($team !== null && count($team->members) === 0){
				$this->broadcast('game.team-eliminated', ['team' => $team->name]);
			}
			$this->checkWinner();
		} else {
			$this->respawn[$name] = $this->respawnSeconds;
			$this->plugin->getMsg()->send($victim, 'game.respawn-in', ['seconds' => $this->respawnSeconds]);
		}
	}
	public function prepareRespawn(Player $player, \pocketmine\event\player\PlayerRespawnEvent $event) : bool{
		$name = strtolower($player->getName());
		if(!isset($this->players[$name]) && !isset($this->spectators[$name])){
			return false;
		}
		$target = $this->lobby;
		$team = $this->getPlayerTeam($player);
		if($team !== null && $team->bedAlive && isset($this->respawn[$name]) && $team->spawn !== null){
			$target = $team->spawn;
		}
		if($target !== null){
			$event->setRespawnPosition($target);
		}
		return true;
	}
	public function afterRespawn(Player $player) : void{
		$name = strtolower($player->getName());
		if(!isset($this->players[$name]) && !isset($this->spectators[$name])){
			return;
		}
		if($this->state === self::STATE_WAITING || $this->state === self::STATE_STARTING){
			if($this->lobby !== null){
				$player->teleport($this->lobby);
			}
			$player->setGamemode(GameMode::ADVENTURE());
			return;
		}
		$player->setGamemode(GameMode::SPECTATOR());
		if($this->lobby !== null && $player->getWorld()->getFolderName() === $this->worldName){
			$player->teleport($this->lobby);
		}
		if(isset($this->spectators[$name])){
			$this->plugin->getMsg()->send($player, 'game.spectating');
		}
	}
	private function respawnPlayer(Player $player) : void{
		$team = $this->getPlayerTeam($player);
		if($team === null){
			return;
		}
		$spawn = $team->spawn ?? $this->lobby;
		if($spawn !== null){
			$player->teleport($spawn);
		}
		$player->setGamemode(GameMode::SURVIVAL());
		$this->resetPlayer($player);
		$this->giveKit($player);
		$this->protect($player);
		$this->plugin->getMsg()->send($player, 'game.respawned');
	}
	private function protect(Player $player) : void{
		$seconds = max(0, (int) $this->plugin->getConfig()->getNested('game.respawn-protection', 3));
		if($seconds > 0){
			$this->protectedUntil[strtolower($player->getName())] = time() + $seconds;
		}
	}
	public function isProtected(Player $player) : bool{
		$until = $this->protectedUntil[strtolower($player->getName())] ?? 0;
		return $until > time();
	}
	public function getTeamAtBed(Vector3 $position) : ?Team{
		foreach($this->teams as $team){
			if($team->bed !== null &&
				$team->bed->getFloorX() === $position->getFloorX() &&
				$team->bed->getFloorY() === $position->getFloorY() &&
				$team->bed->getFloorZ() === $position->getFloorZ()){
				return $team;
			}
		}
		return null;
	}
	public function handleBedBreak(Player $breaker, Team $team) : void{
		if(!$team->bedAlive || $team->bed === null){
			return;
		}
		$breakerTeam = $this->getPlayerTeam($breaker);
		if($breakerTeam !== null && $breakerTeam->id === $team->id){
			return;
		}
		$team->bedAlive = false;
		$this->destroyBedBlock($team);
		$this->plugin->getStats()->addBedBroken($breaker->getName());
		$this->plugin->getStats()->addXp($breaker->getName(), 25);
		$this->broadcast('game.bed-destroyed-broadcast', ['player' => $breaker->getName(), 'team' => $team->name]);
		$this->plugin->getMsg()->send($breaker, 'game.bed-destroyed-enemy', ['team' => $team->name]);
		foreach(array_keys($team->members) as $memberName){
			$member = $this->plugin->getServer()->getPlayerExact($memberName);
			if($member !== null){
				$this->plugin->getMsg()->send($member, 'game.bed-destroyed-self');
			}
		}
	}
	private function placeBed(Team $team) : void{
		$world = $this->getWorld();
		if($world === null || $team->bed === null){
			return;
		}
		$world->setBlock($team->bed, VanillaBlocks::BED()->setColor($team->getDyeColor()));
	}
	private function destroyBedBlock(Team $team) : void{
		$world = $this->getWorld();
		if($world === null || $team->bed === null){
			return;
		}
		$world->setBlock($team->bed, VanillaBlocks::AIR());
	}
}
