<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\listener;

use MrLemonIR\BedWarsUI\arena\Arena;
use MrLemonIR\BedWarsUI\BedWarsPlugin;
use MrLemonIR\BedWarsUI\entity\Minion;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityExplodeEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\Explosion;
use pocketmine\world\Position;

final class GameListener implements Listener{
    public function __construct(private BedWarsPlugin $plugin){}

    public function onInteract(PlayerInteractEvent $event) : void{
        $player = $event->getPlayer();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena !== null){
            if($arena->isWaiting() || $arena->isSpectator($player) || !$arena->isParticipating($player)){
                $event->cancel();
            }
            return;
        }
        if($this->isArenaWorld($player)){
            $event->cancel();
        }
    }

    public function onItemUse(PlayerItemUseEvent $event) : void{
        $player = $event->getPlayer();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null || !$arena->isRunning() || !$arena->isParticipating($player)){
            return;
        }
        $item = $event->getItem();
        $tag = $item->getNamedTag();
        $id = $tag->getString('bw_item', '');
        if($id === ''){
            return;
        }
        $msg = $this->plugin->getMsg();
        switch($id){
            case 'shop':
                $event->cancel();
                $this->plugin->getMenuForms()->openShop($player);
                break;
            case 'tracker':
                $event->cancel();
                $arena->fireTracker($player);
                break;
            case 'fireball':
                $event->cancel();
                $this->consumeHeld($player);
                $this->launchFireball($player, $arena);
                break;
            case 'golem':
            case 'silverfish':
                $event->cancel();
                if($arena->spawnMinion($player, $id)){
                    $this->consumeHeld($player);
                    $msg->send($player, $id === 'golem' ? 'item.golem-spawned' : 'item.silverfish-spawned');
                }
                break;
            case 'popup_tower':
                $event->cancel();
                if($arena->buildPopupTower($player)){
                    $this->consumeHeld($player);
                    $msg->send($player, 'item.popup-tower-placed');
                } else {
                    $msg->send($player, 'item.popup-tower-failed');
                }
                break;
        }
    }

    private function consumeHeld(Player $player) : void{
        $hand = $player->getInventory()->getItemInHand();
        if($hand->getCount() <= 1){
            $player->getInventory()->setItemInHand(VanillaItems::AIR());
        } else {
            $player->getInventory()->setItemInHand($hand->setCount($hand->getCount() - 1));
        }
    }

    private function launchFireball(Player $player, Arena $arena) : void{
        $world = $player->getWorld();
        $direction = $player->getDirectionVector()->multiply(6);
        $target = $player->getEyePos()->add($direction->getX(), $direction->getY(), $direction->getZ());
        $position = new Position($target->getX(), $target->getY(), $target->getZ(), $world);
        $explosion = new Explosion($position, 2.5, $player);
        $explosion->explodeB();
    }

    public function onPlace(BlockPlaceEvent $event) : void{
        $player = $event->getPlayer();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null){
            if($this->isArenaWorld($player)){
                $event->cancel();
            }
            return;
        }
        if(!$arena->isRunning() || !$arena->isParticipating($player)){
            $event->cancel();
            return;
        }
        $item = $event->getItem();
        $isTnt = $item->getTypeId() === VanillaBlocks::TNT()->asItem()->getTypeId();
        foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
            $pos = new Vector3((int) $x, (int) $y, (int) $z);
            if(!$arena->canModifyBlock($player, $pos)){
                $event->cancel();
                return;
            }
            if($isTnt){
                $event->cancel();
                $this->consumeHeld($player);
                $arena->spawnTnt($player, $pos);
                return;
            }
            $arena->trackPlacedBlock($pos);
        }
    }

    public function onBreak(BlockBreakEvent $event) : void{
        $player = $event->getPlayer();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null){
            if($this->isArenaWorld($player)){
                $event->cancel();
            }
            return;
        }
        if(!$arena->isRunning() || !$arena->isParticipating($player)){
            $event->cancel();
            return;
        }
        $pos = $event->getBlock()->getPosition();
        $bedTeam = $arena->getTeamAtBed($pos);
        if($bedTeam !== null){
            $event->cancel();
            if(!$bedTeam->bedAlive){
                $this->plugin->getMsg()->send($player, 'game.bed-already-destroyed');
                return;
            }
            $ownTeam = $arena->getPlayerTeam($player);
            if($ownTeam !== null && $ownTeam->id === $bedTeam->id){
                $this->plugin->getMsg()->send($player, 'game.cannot-break-own-bed');
                return;
            }
            $arena->handleBedBreak($player, $bedTeam);
            return;
        }
        if(!$arena->isPlacedBlock($pos)){
            $event->cancel();
            return;
        }
        $arena->untrackPlacedBlock($pos);
    }

    public function onDamage(EntityDamageEvent $event) : void{
        $entity = $event->getEntity();
        if(!$entity instanceof Player){
            return;
        }
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($entity);
        if($arena === null){
            return;
        }
        if($arena->isWaiting() || $arena->isSpectator($entity) || $arena->isProtected($entity)){
            $event->cancel();
        }
    }

    public function onDamageByEntity(EntityDamageByEntityEvent $event) : void{
        $victim = $event->getEntity();
        $damager = $event->getDamager();
        if($victim instanceof Player){
            $arena = $this->plugin->getArenaManager()->getArenaByPlayer($victim);
            if($arena === null){
                return;
            }
            $victimTeam = $arena->getPlayerTeam($victim);
            if($damager instanceof Player){
                if($victimTeam !== null && $victimTeam->id === $arena->getPlayerTeamId($damager)){
                    $event->cancel();
                    return;
                }
                if(!$arena->isRunning() || !$arena->isParticipating($damager)){
                    $event->cancel();
                    return;
                }
            } elseif($damager instanceof Minion){
                if($victimTeam !== null && $victimTeam->id === $damager->getTeamId()){
                    $event->cancel();
                }
            }
        } elseif($victim instanceof Minion && $damager instanceof Player){
            $arena = $this->plugin->getArenaManager()->getArenaByPlayer($damager);
            if($arena !== null && $arena->getPlayerTeamId($damager) === $victim->getTeamId()){
                $event->cancel();
            }
        }
    }

    public function onDeath(PlayerDeathEvent $event) : void{
        $player = $event->getPlayer();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null){
            return;
        }
        $event->setDrops([]);
        if(!$arena->isRunning()){
            return;
        }
        $event->setKeepInventory(false);
        $killer = null;
        $last = $player->getLastDamageCause();
        if($last instanceof EntityDamageByEntityEvent){
            $damager = $last->getDamager();
            if($damager instanceof Player){
                $killer = $damager;
            }
        }
        $arena->handleDeath($player, $killer);
    }

    public function onRespawn(PlayerRespawnEvent $event) : void{
        $player = $event->getPlayer();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null){
            return;
        }
        if(!$arena->prepareRespawn($player, $event)){
            return;
        }
        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $arena) : void{
            if(!$player->isClosed() && $arena->isInArena($player)){
                $arena->afterRespawn($player);
            }
        }), 1);
    }

    public function onMove(PlayerMoveEvent $event) : void{
        $player = $event->getPlayer();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null || !$arena->isRunning() || !$arena->isParticipating($player)){
            return;
        }
        if($arena->isVoidPosition($event->getTo())){
            $player->kill();
        }
    }

    public function onDrop(PlayerDropItemEvent $event) : void{
        $player = $event->getPlayer();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena !== null && ($arena->isWaiting() || $arena->isSpectator($player))){
            $event->cancel();
        }
    }

    public function onExplode(EntityExplodeEvent $event) : void{
        $world = $event->getPosition()->getWorld();
        $arena = $this->getArenaByWorld($world->getFolderName());
        if($arena === null){
            return;
        }
        $keep = [];
        foreach($event->getBlockList() as $block){
            $pos = $block->getPosition();
            if($arena->isRunning() && $arena->isPlacedBlock($pos)){
                $keep[] = $block;
                $arena->untrackPlacedBlock($pos);
            }
        }
        $event->setBlockList($keep);
    }

    public function onQuit(PlayerQuitEvent $event) : void{
        $player = $event->getPlayer();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena !== null){
            $arena->leave($player, true);
        }
        $this->plugin->getMsg()->clearOverride($player);
        $this->plugin->getStats()->save();
    }

    private function isArenaWorld(Player $player) : bool{
        return $this->getArenaByWorld($player->getWorld()->getFolderName()) !== null;
    }

    private function getArenaByWorld(string $worldName) : ?Arena{
        foreach($this->plugin->getArenaManager()->getArenas() as $arena){
            if($arena->getWorldName() === $worldName){
                return $arena;
            }
        }
        return null;
    }
}
