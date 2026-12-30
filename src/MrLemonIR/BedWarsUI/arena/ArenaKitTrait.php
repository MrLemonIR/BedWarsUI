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
trait ArenaKitTrait{
	public function isWorld(?World $world) : bool{
		return $world !== null && $world->getFolderName() === $this->worldName;
	}
	public function canModifyBlock(Player $player, Vector3 $position) : bool{
		if(!$this->isRunning() || !$this->isParticipating($player)){
			return false;
		}
		if(!$this->isWorld($player->getWorld())){
			return false;
		}
		$y = $position->getFloorY();
		return $y >= $this->buildMinY && $y <= $this->buildMaxY;
	}
	public static function blockKey(Vector3 $position) : string{
		return $position->getFloorX() . ':' . $position->getFloorY() . ':' . $position->getFloorZ();
	}
	public function trackPlacedBlock(Vector3 $position) : void{
		$this->placedBlocks[self::blockKey($position)] = true;
	}
	public function isPlacedBlock(Vector3 $position) : bool{
		return isset($this->placedBlocks[self::blockKey($position)]);
	}
	public function untrackPlacedBlock(Vector3 $position) : void{
		unset($this->placedBlocks[self::blockKey($position)]);
	}
	public function getPlacedBlocks() : array{
		return $this->placedBlocks;
	}
	public function isVoidPosition(Vector3 $position) : bool{
		return $position->getY() < $this->voidY;
	}
	public function resetPlayer(Player $player) : void{
		$player->getInventory()->clearAll();
		$player->getArmorInventory()->clearAll();
		$player->getCursorInventory()->clearAll();
		$player->getEffects()->clear();
		$player->setHealth($player->getMaxHealth());
		$player->getHungerManager()->setFood(20.0);
		$player->getHungerManager()->setSaturation(20.0);
		$player->setAllowFlight(false);
		$player->setFlying(false);
	}
	public function giveKit(Player $player) : void{
		$team = $this->getPlayerTeam($player);
		if($team === null){
			return;
		}
		$this->resetPlayer($player);
		$dye = $team->getDyeColor();
		$rgb = $dye->getRgbValue();
		$helmet = VanillaItems::LEATHER_CAP();
		$chest = VanillaItems::LEATHER_TUNIC();
		$legs = VanillaItems::LEATHER_PANTS();
		$boots = VanillaItems::LEATHER_BOOTS();
		foreach([$helmet, $chest, $legs, $boots] as $piece){
			if($piece instanceof Armor){
				$piece->setCustomColor($rgb);
			}
		}
		$armor = $player->getArmorInventory();
		$armor->setHelmet($this->applyProtection($helmet, $team));
		$armor->setChestplate($this->applyProtection($chest, $team));
		$armor->setLeggings($this->applyProtection($legs, $team));
		$armor->setBoots($this->applyProtection($boots, $team));
		$sword = $this->applySharpness(VanillaItems::WOODEN_SWORD(), $team);
		$player->getInventory()->setItem(0, $sword);
		$shopItem = VanillaItems::NETHER_STAR();
		$shopItem->setCustomName($this->plugin->getMsg()->text($player, 'item.shop'));
		$shopItem->setLore([$this->plugin->getMsg()->text($player, 'item.shop-lore')]);
		$shopTag = $shopItem->getNamedTag();
		$shopTag->setString('bw_item', 'shop');
		$shopItem->setNamedTag($shopTag);
		$player->getInventory()->setItem(1, $shopItem);
		$compass = VanillaItems::COMPASS();
		$compass->setCustomName($this->plugin->getMsg()->text($player, 'item.tracker'));
		$compass->setLore([$this->plugin->getMsg()->text($player, 'item.tracker-lore')]);
		$tag = $compass->getNamedTag();
		$tag->setString('bw_item', 'tracker');
		$compass->setNamedTag($tag);
		$player->getInventory()->setItem(8, $compass);
	}
	private function applySharpness(Item $item, Team $team) : Item{
		if($team->sharpness > 0 && $item instanceof Sword){
			$item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::SHARPNESS(), min(5, $team->sharpness)));
		}
		return $item;
	}
	private function applyProtection(Item $item, Team $team) : Item{
		if($team->protection > 0 && $item instanceof Armor){
			$item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::PROTECTION(), min(4, $team->protection)));
		}
		return $item;
	}
	public function applyTeamUpgrades(Team $team) : void{
		foreach(array_keys($team->members) as $memberName){
			$player = $this->plugin->getServer()->getPlayerExact($memberName);
			if($player === null){
				continue;
			}
			$inv = $player->getInventory();
			foreach($inv->getContents() as $slot => $item){
				if($item instanceof Sword && $team->sharpness > 0){
					if($item->hasEnchantment(VanillaEnchantments::SHARPNESS())){
						$item->removeEnchantment(VanillaEnchantments::SHARPNESS());
					}
					$item->addEnchantment(new EnchantmentInstance(VanillaEnchantments::SHARPNESS(), min(5, $team->sharpness)));
					$inv->setItem($slot, $item);
				}
			}
			$armor = $player->getArmorInventory();
			$pieces = [$armor->getHelmet(), $armor->getChestplate(), $armor->getLeggings(), $armor->getBoots()];
			foreach($pieces as $piece){
				if($piece instanceof Armor && $team->protection > 0){
					if($piece->hasEnchantment(VanillaEnchantments::PROTECTION())){
						$piece->removeEnchantment(VanillaEnchantments::PROTECTION());
					}
					$piece->addEnchantment(new EnchantmentInstance(VanillaEnchantments::PROTECTION(), min(4, $team->protection)));
				}
			}
			$armor->setHelmet($pieces[0]);
			$armor->setChestplate($pieces[1]);
			$armor->setLeggings($pieces[2]);
			$armor->setBoots($pieces[3]);
		}
		foreach($this->generators as $index => $entry){
			$generator = $entry['gen'];
			if($generator->getTeamId() === $team->id){
				$generator->setTier(max(1, min(3, 1 + $team->forgeLevel)));
				$this->generators[$index]['gen'] = $generator;
			}
		}
	}
	public function spawnMinion(Player $player, string $type) : bool{
		$team = $this->getPlayerTeam($player);
		if($team === null || !$this->isRunning()){
			return false;
		}
		$location = Location::fromObject($player->getPosition()->add(1.5, 0, 1.5), $player->getWorld(), $player->getLocation()->yaw, 0.0);
		if($type === 'golem'){
			$minion = new IronGolem($location);
			$minion->configureMinion($player, $team->id, 8.0, 1.8, 90, 100.0, 20.0);
		} else {
			$minion = new Silverfish($location);
			$minion->configureMinion($player, $team->id, 2.0, 2.4, 30, 8.0, 14.0);
		}
		$minion->spawnToAll();
		$this->minions[] = $minion;
		return true;
	}
	public function spawnTnt(Player $player, Vector3 $position) : void{
		$world = $player->getWorld();
		$tnt = new PrimedTNT(Location::fromObject(new Position($position->getFloorX() + 0.5, $position->getFloorY(), $position->getFloorZ() + 0.5, $world), $world));
		$tnt->setFuse(60);
		$tnt->setOwningEntity($player);
		$tnt->spawnToAll();
	}
	public function buildPopupTower(Player $player) : bool{
		$world = $player->getWorld();
		$base = $player->getPosition();
		$center = new Vector3($base->getFloorX(), $base->getFloorY(), $base->getFloorZ());
		$wool = VanillaBlocks::WOOL()->setColor($this->getPlayerTeam($player)?->getDyeColor() ?? \pocketmine\block\utils\DyeColor::WHITE());
		$ladder = VanillaBlocks::LADDER();
		$placed = 0;
		for($dy = 0; $dy <= 3; $dy++){
			for($dx = -2; $dx <= 2; $dx++){
				for($dz = -2; $dz <= 2; $dz++){
					if(abs($dx) !== 2 && abs($dz) !== 2){
						continue;
					}
					$pos = $center->add($dx, $dy, $dz);
					if(!$this->canModifyBlock($player, $pos)){
						continue;
					}
					if(!$world->getBlock($pos)->isSolid()){
						$world->setBlock($pos, $wool);
						$this->trackPlacedBlock($pos);
						$placed++;
					}
				}
			}
		}
		if($placed > 0){
			$world->setBlock($center, $ladder);
			$this->trackPlacedBlock($center);
		}
		return $placed > 0;
	}
	public function fireTracker(Player $player) : void{
		$teamId = $this->getPlayerTeamId($player);
		if($teamId === null){
			return;
		}
		$nearest = $this->findNearestEnemyPlayer($player->getWorld(), $player->getLocation(), $teamId, 500.0);
		if($nearest === null){
			$this->plugin->getMsg()->send($player, 'item.tracker-none');
			return;
		}
		$from = $player->getPosition();
		$to = $nearest->getPosition();
		$dist = (int) round($from->distance($to));
		$dx = $to->getFloorX() - $from->getFloorX();
		$dz = $to->getFloorZ() - $from->getFloorZ();
		$this->plugin->getMsg()->send($player, 'item.tracker-result', [
			'player' => $nearest->getName(),
			'distance' => $dist,
			'x' => $to->getFloorX(),
			'y' => $to->getFloorY(),
			'z' => $to->getFloorZ(),
			'dx' => $dx,
			'dz' => $dz,
		]);
	}
	public function findNearestEnemyPlayer(World $world, Vector3 $position, string $teamId, float $range) : ?Player{
		$best = null;
		$bestDist = $range;
		foreach($this->players as $name => $playerTeamId){
			if($playerTeamId === $teamId){
				continue;
			}
			$player = $this->plugin->getServer()->getPlayerExact($name);
			if($player === null || $player->getWorld() !== $world || $player->isClosed()){
				continue;
			}
			$dist = $player->getPosition()->distance($position);
			if($dist <= $bestDist){
				$bestDist = $dist;
				$best = $player;
			}
		}
		return $best;
	}
	public function getOnlineParticipants() : array{
		$result = [];
		foreach(array_keys($this->players) as $name){
			$player = $this->plugin->getServer()->getPlayerExact($name);
			if($player !== null){
				$result[] = $player;
			}
		}
		return $result;
	}
	public function broadcastRaw(string $text, array $params = []) : void{
		$msg = $this->plugin->getMsg();
		$names = array_unique(array_merge(array_keys($this->players), array_keys($this->spectators)));
		foreach($names as $name){
			$player = $this->plugin->getServer()->getPlayerExact($name);
			if($player !== null){
				$player->sendMessage($msg->text($player, $text, $params));
			}
		}
	}
	public function broadcast(string $key, array $params = []) : void{
		$msg = $this->plugin->getMsg();
		$names = array_unique(array_merge(array_keys($this->players), array_keys($this->spectators)));
		foreach($names as $name){
			$player = $this->plugin->getServer()->getPlayerExact($name);
			if($player !== null){
				$player->sendMessage($msg->prefix($msg->langOf($player)) . $msg->text($player, $key, $params));
			}
		}
	}
}
