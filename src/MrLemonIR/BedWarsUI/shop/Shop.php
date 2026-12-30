<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\shop;

use MrLemonIR\BedWarsUI\BedWarsPlugin;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\VanillaEnchantments;
use pocketmine\item\Item;
use pocketmine\item\PotionType;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;

final class Shop{
    public const CATEGORIES = ['blocks', 'weapons', 'armor', 'tools', 'potions', 'misc'];

    public function __construct(private BedWarsPlugin $plugin){}

    public function getCurrencyItem(string $currency) : Item{
        return match($currency){
            'gold' => VanillaItems::GOLD_INGOT(),
            'diamond' => VanillaItems::DIAMOND(),
            'emerald' => VanillaItems::EMERALD(),
            default => VanillaItems::IRON_INGOT(),
        };
    }

    public function currencyName(Player $player, string $currency) : string{
        return $this->plugin->getMsg()->text($player, 'currency.' . $currency);
    }

    private function tagItem(Item $item, string $id) : Item{
        $tag = $item->getNamedTag();
        $tag->setString('bw_item', $id);
        $item->setNamedTag($tag);
        return $item;
    }

    private function named(Player $player, Item $item, string $nameKey, string $loreKey, string $id) : Item{
        $item->setCustomName($this->plugin->getMsg()->text($player, $nameKey));
        $item->setLore([$this->plugin->getMsg()->text($player, $loreKey)]);
        return $this->tagItem($item, $id);
    }

    /**
     * @return array<string, array{item: Item, currency: string, cost: int}>
     */
    public function getCategoryItems(Player $player, string $category) : array{
        $msg = $this->plugin->getMsg();
        $entry = static fn(Item $item, string $currency, int $cost) : array => ['item' => $item, 'currency' => $currency, 'cost' => $cost];
        $team = $this->plugin->getArenaManager()->getArenaByPlayer($player)?->getPlayerTeam($player);
        $woolColor = $team?->getDyeColor() ?? DyeColor::WHITE();

        switch($category){
            case 'blocks':
                return [
                    'wool' => $entry(VanillaBlocks::WOOL()->setColor($woolColor)->asItem()->setCount(16), 'iron', 4),
                    'end_stone' => $entry(VanillaBlocks::END_STONE()->asItem()->setCount(12), 'iron', 12),
                    'planks' => $entry(VanillaBlocks::OAK_PLANKS()->asItem()->setCount(16), 'gold', 4),
                    'obsidian' => $entry(VanillaBlocks::OBSIDIAN()->asItem()->setCount(4), 'emerald', 4),
                    'glass' => $entry(VanillaBlocks::GLASS()->asItem()->setCount(16), 'iron', 12),
                ];
            case 'weapons':
                $stick = VanillaItems::STICK();
                $stick->setCustomName($msg->text($player, 'item.knockback-stick'));
                $stick->addEnchantment(new EnchantmentInstance(VanillaEnchantments::KNOCKBACK(), 1));
                return [
                    'stone_sword' => $entry(VanillaItems::STONE_SWORD(), 'iron', 10),
                    'iron_sword' => $entry(VanillaItems::IRON_SWORD(), 'gold', 7),
                    'diamond_sword' => $entry(VanillaItems::DIAMOND_SWORD(), 'emerald', 4),
                    'knockback_stick' => $entry($stick, 'gold', 5),
                    'bow' => $entry(VanillaItems::BOW(), 'gold', 12),
                    'arrows' => $entry(VanillaItems::ARROW()->setCount(8), 'gold', 2),
                ];
            case 'armor':
                return [
                    'chain_chestplate' => $entry(VanillaItems::CHAINMAIL_CHESTPLATE(), 'iron', 20),
                    'chain_leggings' => $entry(VanillaItems::CHAINMAIL_LEGGINGS(), 'iron', 12),
                    'chain_boots' => $entry(VanillaItems::CHAINMAIL_BOOTS(), 'iron', 8),
                    'iron_chestplate' => $entry(VanillaItems::IRON_CHESTPLATE(), 'gold', 12),
                    'iron_leggings' => $entry(VanillaItems::IRON_LEGGINGS(), 'gold', 8),
                    'iron_boots' => $entry(VanillaItems::IRON_BOOTS(), 'gold', 6),
                    'diamond_chestplate' => $entry(VanillaItems::DIAMOND_CHESTPLATE(), 'emerald', 6),
                    'diamond_leggings' => $entry(VanillaItems::DIAMOND_LEGGINGS(), 'emerald', 4),
                    'diamond_boots' => $entry(VanillaItems::DIAMOND_BOOTS(), 'emerald', 3),
                ];
            case 'tools':
                return [
                    'shears' => $entry(VanillaItems::SHEARS(), 'iron', 20),
                    'wooden_pickaxe' => $entry(VanillaItems::WOODEN_PICKAXE(), 'iron', 10),
                    'stone_pickaxe' => $entry(VanillaItems::STONE_PICKAXE(), 'iron', 20),
                    'iron_pickaxe' => $entry(VanillaItems::IRON_PICKAXE(), 'gold', 4),
                    'diamond_pickaxe' => $entry(VanillaItems::DIAMOND_PICKAXE(), 'emerald', 3),
                    'wooden_axe' => $entry(VanillaItems::WOODEN_AXE(), 'iron', 10),
                    'stone_axe' => $entry(VanillaItems::STONE_AXE(), 'iron', 20),
                    'iron_axe' => $entry(VanillaItems::IRON_AXE(), 'gold', 4),
                    'diamond_axe' => $entry(VanillaItems::DIAMOND_AXE(), 'emerald', 3),
                ];
            case 'potions':
                return [
                    'speed' => $entry(VanillaItems::SPLASH_POTION()->setType(PotionType::SWIFTNESS), 'emerald', 1),
                    'jump' => $entry(VanillaItems::SPLASH_POTION()->setType(PotionType::LEAPING), 'emerald', 1),
                    'invisibility' => $entry(VanillaItems::SPLASH_POTION()->setType(PotionType::INVISIBILITY), 'emerald', 2),
                    'regeneration' => $entry(VanillaItems::SPLASH_POTION()->setType(PotionType::REGENERATION), 'emerald', 2),
                    'healing' => $entry(VanillaItems::SPLASH_POTION()->setType(PotionType::HEALING), 'emerald', 1),
                ];
            case 'misc':
                return [
                    'apple' => $entry(VanillaItems::APPLE()->setCount(2), 'iron', 2),
                    'golden_apple' => $entry(VanillaItems::GOLDEN_APPLE(), 'gold', 1),
                    'ender_pearl' => $entry(VanillaItems::ENDER_PEARL(), 'emerald', 4),
                    'fireball' => $entry($this->named($player, VanillaItems::FIRE_CHARGE(), 'item.fireball', 'item.fireball-lore', 'fireball'), 'iron', 40),
                    'tnt' => $entry(VanillaBlocks::TNT()->asItem(), 'gold', 4),
                    'popup_tower' => $entry($this->named($player, VanillaBlocks::CHEST()->asItem(), 'item.popup-tower', 'item.popup-tower-lore', 'popup_tower'), 'iron', 20),
                    'tracker' => $entry($this->named($player, VanillaItems::COMPASS(), 'item.tracker', 'item.tracker-lore', 'tracker'), 'gold', 1),
                    'golem' => $entry($this->named($player, VanillaItems::EGG(), 'item.golem', 'item.golem-lore', 'golem'), 'iron', 40),
                    'silverfish' => $entry($this->named($player, VanillaItems::EGG(), 'item.silverfish', 'item.silverfish-lore', 'silverfish'), 'iron', 20),
                ];
        }
        return [];
    }

    public function getItemDisplayName(Player $player, Item $item) : string{
        $custom = $item->getCustomName();
        if($custom !== ''){
            return $custom;
        }
        return $item->getVanillaName();
    }

    public function countResource(Player $player, string $currency) : int{
        $typeId = $this->getCurrencyItem($currency)->getTypeId();
        $total = 0;
        foreach($player->getInventory()->getContents() as $item){
            if($item->getTypeId() === $typeId){
                $total += $item->getCount();
            }
        }
        return $total;
    }

    public function removeResource(Player $player, string $currency, int $amount) : bool{
        if($amount <= 0){
            return true;
        }
        if($this->countResource($player, $currency) < $amount){
            return false;
        }
        $typeId = $this->getCurrencyItem($currency)->getTypeId();
        $remaining = $amount;
        $inv = $player->getInventory();
        foreach($inv->getContents() as $slot => $item){
            if($remaining <= 0){
                break;
            }
            if($item->getTypeId() !== $typeId){
                continue;
            }
            $take = min($remaining, $item->getCount());
            $newCount = $item->getCount() - $take;
            $inv->setItem($slot, $newCount > 0 ? $item->setCount($newCount) : VanillaItems::AIR());
            $remaining -= $take;
        }
        return $remaining <= 0;
    }

    public function purchase(Player $player, string $category, int $index) : bool{
        $msg = $this->plugin->getMsg();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null || !$arena->isRunning() || !$arena->isParticipating($player)){
            $msg->send($player, 'shop.not-in-game');
            return false;
        }
        $entries = array_values($this->getCategoryItems($player, $category));
        $entry = $entries[$index] ?? null;
        if($entry === null){
            return false;
        }
        if(!$this->removeResource($player, $entry['currency'], $entry['cost'])){
            $msg->send($player, 'shop.insufficient', [
                'cost' => $entry['cost'],
                'currency' => $this->currencyName($player, $entry['currency']),
            ]);
            return false;
        }
        $item = $entry['item'];
        $displayName = $this->getItemDisplayName($player, $item);
        $leftover = $player->getInventory()->addItem($item);
        foreach($leftover as $drop){
            $player->getWorld()->dropItem($player->getPosition(), $drop);
        }
        $msg->send($player, 'shop.purchased', [
            'item' => $displayName,
            'cost' => $entry['cost'],
            'currency' => $this->currencyName($player, $entry['currency']),
        ]);
        return true;
    }

    /**
     * @return array<int, array{id: string, level: int, max: int, cost: ?int}>
     */
    public function getUpgrades(Player $player) : array{
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        $team = $arena?->getPlayerTeam($player);
        $result = [];
        foreach(['sharpness', 'protection', 'forge', 'trap'] as $id){
            $max = (int) $this->plugin->getConfig()->getNested('upgrades.' . $id . '.max', 0);
            $costs = $this->plugin->getConfig()->getNested('upgrades.' . $id . '.costs', []);
            if(!is_array($costs)){
                $costs = [];
            }
            $level = 0;
            if($team !== null){
                if($id === 'sharpness'){
                    $level = $team->sharpness;
                } elseif($id === 'protection'){
                    $level = $team->protection;
                } elseif($id === 'forge'){
                    $level = $team->forgeLevel;
                } elseif($id === 'trap'){
                    $level = $team->trap ? 1 : 0;
                }
            }
            $cost = ($level < $max && isset($costs[$level]) && is_numeric($costs[$level])) ? (int) $costs[$level] : null;
            $result[] = ['id' => $id, 'level' => $level, 'max' => $max, 'cost' => $cost];
        }
        return $result;
    }

    public function buyUpgrade(Player $player, string $upgradeId) : bool{
        $msg = $this->plugin->getMsg();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null || !$arena->isRunning() || !$arena->isParticipating($player)){
            $msg->send($player, 'shop.not-in-game');
            return false;
        }
        $team = $arena->getPlayerTeam($player);
        if($team === null){
            return false;
        }
        $info = null;
        foreach($this->getUpgrades($player) as $upgrade){
            if($upgrade['id'] === $upgradeId){
                $info = $upgrade;
                break;
            }
        }
        if($info === null){
            return false;
        }
        if($info['cost'] === null){
            $msg->send($player, 'shop.max-tier');
            return false;
        }
        $cost = $info['cost'];
        if(!$this->removeResource($player, 'diamond', $cost)){
            $msg->send($player, 'shop.insufficient', ['cost' => $cost, 'currency' => $this->currencyName($player, 'diamond')]);
            return false;
        }
        switch($upgradeId){
            case 'sharpness':
                $team->sharpness++;
                break;
            case 'protection':
                $team->protection++;
                break;
            case 'forge':
                $team->forgeLevel++;
                break;
            case 'trap':
                $team->trap = true;
                break;
        }
        $arena->applyTeamUpgrades($team);
        $msg->send($player, 'shop.upgrade-bought-self', [
            'upgrade' => $msg->text($player, 'upgrade.' . $upgradeId),
            'level' => $info['level'] + 1,
        ]);
        $arena->broadcast('shop.upgrade-bought', ['team' => $team->name]);
        return true;
    }
}
