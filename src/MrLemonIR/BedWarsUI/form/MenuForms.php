<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\form;

use jojoe77777\FormAPI\CustomForm;
use jojoe77777\FormAPI\SimpleForm;
use MrLemonIR\BedWarsUI\arena\Arena;
use MrLemonIR\BedWarsUI\BedWarsPlugin;
use MrLemonIR\BedWarsUI\shop\Shop;
use pocketmine\player\Player;

final class MenuForms{
    public function __construct(private BedWarsPlugin $plugin){}

    public function openMain(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        $content = $msg->text($player, 'menu.content') . "\n" . $msg->text($player, 'menu.level-line', [
            'level' => $this->plugin->getStats()->getLevel($player->getName()),
            'xp' => $this->plugin->getStats()->getXpIntoLevel($player->getName()),
        ]);
        if($arena !== null){
            $content .= "\n" . $msg->text($player, 'menu.in-arena', ['arena' => $arena->getName()]);
        }
        $keys = [];
        $form = new SimpleForm(function(Player $player, mixed $data) use (&$keys) : void{
            if(!is_int($data)){
                return;
            }
            $key = $keys[$data] ?? null;
            if($key === null){
                return;
            }
            $msg = $this->plugin->getMsg();
            switch($key){
                case 'arenas':
                    $this->openArenaList($player);
                    break;
                case 'quick':
                    $this->joinBest($player);
                    break;
                case 'shop':
                    $this->openShop($player);
                    break;
                case 'stats':
                    $this->openStats($player, $player->getName());
                    break;
                case 'leaderboard':
                    $this->openLeaderboard($player, 'wins');
                    break;
                case 'setup':
                    if($player->hasPermission('bedwars.setup')){
                        $this->plugin->getSetupForms()->openMain($player);
                    } else {
                        $msg->send($player, 'general.no-permission');
                    }
                    break;
                case 'admin':
                    if($player->hasPermission('bedwars.admin')){
                        $this->openAdmin($player);
                    } else {
                        $msg->send($player, 'general.no-permission');
                    }
                    break;
                case 'language':
                    $this->openLanguage($player);
                    break;
                case 'leave':
                    $this->leaveArena($player);
                    break;
            }
        });
        $form->setTitle($msg->text($player, 'menu.title'));
        $form->setContent($content);
        $add = static function(string $text, string $key) use ($form, &$keys) : void{
            $form->addButton($text);
            $keys[] = $key;
        };
        $add($msg->text($player, 'menu.play'), 'arenas');
        $add($msg->text($player, 'menu.quick-join'), 'quick');
        $add($msg->text($player, 'menu.shop'), 'shop');
        $add($msg->text($player, 'menu.stats'), 'stats');
        $add($msg->text($player, 'menu.leaderboard'), 'leaderboard');
        if($player->hasPermission('bedwars.setup')){
            $add($msg->text($player, 'menu.setup'), 'setup');
        }
        if($player->hasPermission('bedwars.admin')){
            $add($msg->text($player, 'menu.admin'), 'admin');
        }
        $add($msg->text($player, 'menu.language'), 'language');
        if($arena !== null){
            $add($msg->text($player, 'menu.leave'), 'leave');
        }
        $add($msg->text($player, 'menu.close'), 'close');
        $player->sendForm($form);
    }

    private function resourcesText(Player $player) : string{
        $msg = $this->plugin->getMsg();
        $shop = $this->plugin->getShop();
        $parts = [];
        foreach(['iron', 'gold', 'diamond', 'emerald'] as $currency){
            $parts[] = $msg->text($player, 'currency.' . $currency) . ': ' . $shop->countResource($player, $currency);
        }
        return $msg->text($player, 'shop.resources', ['resources' => implode(' | ', $parts)]);
    }

    private function canUseShop(Player $player) : bool{
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null || !$arena->isRunning() || !$arena->isParticipating($player)){
            $this->plugin->getMsg()->send($player, 'shop.not-in-game');
            return false;
        }
        return true;
    }

    public function openShop(Player $player) : void{
        if(!$this->canUseShop($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $categories = Shop::CATEGORIES;
        $form = new SimpleForm(function(Player $player, mixed $data) use ($categories) : void{
            if(!is_int($data)){
                return;
            }
            $category = $categories[$data] ?? null;
            if($category !== null){
                $this->openShopCategory($player, $category);
            } elseif($data === count($categories)){
                $this->openUpgrades($player);
            } elseif($data === count($categories) + 1){
                $this->openMain($player);
            }
        });
        $form->setTitle($msg->text($player, 'shop.title'));
        $form->setContent($this->resourcesText($player) . "\n" . $msg->text($player, 'shop.categories-content'));
        foreach($categories as $category){
            $form->addButton($msg->text($player, 'shop.category.' . $category));
        }
        $form->addButton($msg->text($player, 'shop.team-upgrades'));
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    public function openShopCategory(Player $player, string $category) : void{
        if(!$this->canUseShop($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $shop = $this->plugin->getShop();
        $entries = array_values($shop->getCategoryItems($player, $category));
        $form = new SimpleForm(function(Player $player, mixed $data) use ($category, $entries) : void{
            if(!is_int($data)){
                return;
            }
            $entry = $entries[$data] ?? null;
            if($entry === null){
                $this->openShop($player);
                return;
            }
            $this->plugin->getShop()->purchase($player, $category, $data);
            $this->openShopCategory($player, $category);
        });
        $form->setTitle($msg->text($player, 'shop.category-title', ['category' => $msg->text($player, 'shop.category.' . $category)]));
        $form->setContent($this->resourcesText($player) . "\n" . $msg->text($player, 'shop.category-content'));
        foreach($entries as $entry){
            $item = $entry['item'];
            $form->addButton($msg->text($player, 'shop.item-button', [
                'item' => $shop->getItemDisplayName($player, $item),
                'count' => $item->getCount(),
                'cost' => $entry['cost'],
                'currency' => $shop->currencyName($player, $entry['currency']),
            ]));
        }
        $form->addButton($msg->text($player, 'shop.back-to-categories'));
        $player->sendForm($form);
    }

    public function openUpgrades(Player $player) : void{
        if(!$this->canUseShop($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $shop = $this->plugin->getShop();
        $upgrades = $shop->getUpgrades($player);
        $form = new SimpleForm(function(Player $player, mixed $data) use ($upgrades) : void{
            if(!is_int($data)){
                return;
            }
            $upgrade = $upgrades[$data] ?? null;
            if($upgrade === null){
                $this->openShop($player);
                return;
            }
            $this->plugin->getShop()->buyUpgrade($player, $upgrade['id']);
            $this->openUpgrades($player);
        });
        $form->setTitle($msg->text($player, 'shop.team-upgrades'));
        $form->setContent($this->resourcesText($player) . "\n" . $msg->text($player, 'shop.upgrades-content'));
        foreach($upgrades as $upgrade){
            $name = $msg->text($player, 'upgrade.' . $upgrade['id']);
            if($upgrade['cost'] === null){
                $text = $msg->text($player, 'shop.upgrade-max', ['upgrade' => $name, 'level' => $upgrade['level'], 'max' => $upgrade['max']]);
            } else {
                $text = $msg->text($player, 'shop.upgrade-button', [
                    'upgrade' => $name,
                    'level' => $upgrade['level'],
                    'max' => $upgrade['max'],
                    'cost' => $upgrade['cost'],
                    'currency' => $shop->currencyName($player, 'diamond'),
                ]);
            }
            $form->addButton($text);
        }
        $form->addButton($msg->text($player, 'shop.back-to-categories'));
        $player->sendForm($form);
    }

    private function leaveArena(Player $player) : void{
        $arena = $this->plugin->getArenaManager()->getArenaByPlayer($player);
        if($arena === null){
            $this->plugin->getMsg()->send($player, 'game.not-in-arena');
            return;
        }
        $arena->leave($player);
    }

    public function openArenaList(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $arenas = array_values($this->plugin->getArenaManager()->getArenas());
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arenas) : void{
            if(!is_int($data)){
                return;
            }
            $arena = $arenas[$data] ?? null;
            if($arena === null){
                $this->openMain($player);
                return;
            }
            $this->joinArena($player, $arena);
        });
        $form->setTitle($msg->text($player, 'arena-list.title'));
        $form->setContent($msg->text($player, 'arena-list.content'));
        foreach($arenas as $arena){
            $form->addButton($arena->getName() . "\n" . $msg->text($player, 'arena-list.line', [
                'players' => $arena->getPlayerCount(),
                'max' => $arena->getMaxPlayers(),
                'state' => $arena->getState(),
                'mode' => $arena->getMode(),
            ]));
        }
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    public function joinArena(Player $player, Arena $arena) : void{
        $msg = $this->plugin->getMsg();
        if($this->plugin->getArenaManager()->getArenaByPlayer($player) !== null){
            $msg->send($player, 'game.already-in-arena');
            return;
        }
        $error = $arena->join($player);
        if($error !== ''){
            $msg->send($player, $error);
        }
    }

    public function joinBest(Player $player) : void{
        $msg = $this->plugin->getMsg();
        if($this->plugin->getArenaManager()->getArenaByPlayer($player) !== null){
            $msg->send($player, 'game.already-in-arena');
            return;
        }
        $arena = $this->plugin->getArenaManager()->findJoinableArena();
        if($arena === null){
            $msg->send($player, 'game.no-arena');
            return;
        }
        $error = $arena->join($player);
        if($error !== ''){
            $msg->send($player, $error);
        }
    }

    public function openStats(Player $player, string $targetName) : void{
        $msg = $this->plugin->getMsg();
        $stats = $this->plugin->getStats()->getStats($targetName);
        $content = implode("\n", [
            $msg->text($player, 'stats.header', ['player' => $targetName]),
            $msg->text($player, 'stats.kills', ['value' => $stats['kills']]),
            $msg->text($player, 'stats.final-kills', ['value' => $stats['final_kills']]),
            $msg->text($player, 'stats.beds-broken', ['value' => $stats['beds_broken']]),
            $msg->text($player, 'stats.wins', ['value' => $stats['wins']]),
            $msg->text($player, 'stats.losses', ['value' => $stats['losses']]),
            $msg->text($player, 'stats.level', [
                'level' => $this->plugin->getStats()->getLevel($targetName),
                'xp' => $this->plugin->getStats()->getXpIntoLevel($targetName),
            ]),
        ]);
        $form = new SimpleForm(function(Player $player, mixed $data) : void{
            if($data !== null){
                $this->openMain($player);
            }
        });
        $form->setTitle($msg->text($player, 'stats.title'));
        $form->setContent($content);
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    public function openLeaderboard(Player $player, string $field = 'wins') : void{
        $msg = $this->plugin->getMsg();
        $fields = ['wins', 'kills', 'final_kills', 'beds_broken', 'xp'];
        $rows = $this->plugin->getStats()->getLeaderboard($field, 10);
        $lines = [$msg->text($player, 'leaderboard.header', ['field' => $msg->text($player, 'leaderboard.field.' . $field)])];
        $place = 1;
        foreach($rows as $row){
            $lines[] = $msg->text($player, 'leaderboard.line', ['place' => $place, 'player' => $row['name'], 'value' => $row['value']]);
            $place++;
        }
        if(count($rows) === 0){
            $lines[] = $msg->text($player, 'leaderboard.empty');
        }
        $form = new CustomForm(function(Player $player, mixed $data) use ($fields) : void{
            if(!is_array($data)){
                return;
            }
            $index = is_int($data[0] ?? null) ? $data[0] : 0;
            $this->openLeaderboard($player, $fields[$index] ?? 'wins');
        });
        $form->setTitle($msg->text($player, 'leaderboard.title'));
        $form->addDropdown($msg->text($player, 'leaderboard.field-label'), [
            $msg->text($player, 'leaderboard.field.wins'),
            $msg->text($player, 'leaderboard.field.kills'),
            $msg->text($player, 'leaderboard.field.final_kills'),
            $msg->text($player, 'leaderboard.field.beds_broken'),
            $msg->text($player, 'leaderboard.field.xp'),
        ], max(0, (int) array_search($field, $fields, true)));
        $form->addLabel(implode("\n", $lines));
        $player->sendForm($form);
    }

    public function openLanguage(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $form = new SimpleForm(function(Player $player, mixed $data) : void{
            if(!is_int($data)){
                return;
            }
            $lang = $data === 0 ? 'en' : ($data === 1 ? 'fa' : null);
            if($lang === null){
                $this->openMain($player);
                return;
            }
            $this->plugin->getMsg()->setOverride($player, $lang);
            $this->plugin->getMsg()->send($player, 'general.lang-set');
            $this->openMain($player);
        });
        $form->setTitle($msg->text($player, 'language.title'));
        $form->setContent($msg->text($player, 'language.content'));
        $form->addButton($msg->text($player, 'language.english'));
        $form->addButton($msg->text($player, 'language.persian'));
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    public function openAdmin(Player $player) : void{
        $msg = $this->plugin->getMsg();
        if(!$player->hasPermission('bedwars.admin')){
            $msg->send($player, 'general.no-permission');
            return;
        }
        $form = new SimpleForm(function(Player $player, mixed $data) : void{
            if(!is_int($data)){
                return;
            }
            $msg = $this->plugin->getMsg();
            switch($data){
                case 0:
                    $this->plugin->getArenaManager()->save();
                    $this->plugin->getStats()->save();
                    $msg->send($player, 'admin.saved');
                    break;
                case 1:
                    $this->plugin->reloadAll();
                    $msg->send($player, 'general.reloaded');
                    break;
                case 2:
                    $this->openForceStart($player);
                    return;
                case 3:
                    $this->openForceStop($player);
                    return;
                case 4:
                    $this->openResetStats($player);
                    return;
            }
            $this->openAdmin($player);
        });
        $form->setTitle($msg->text($player, 'admin.title'));
        $form->setContent($msg->text($player, 'admin.content', ['arenas' => count($this->plugin->getArenaManager()->getArenas())]));
        $form->addButton($msg->text($player, 'admin.save'));
        $form->addButton($msg->text($player, 'admin.reload'));
        $form->addButton($msg->text($player, 'admin.force-start'));
        $form->addButton($msg->text($player, 'admin.force-stop'));
        $form->addButton($msg->text($player, 'admin.reset-stats'));
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function openForceStart(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $arenas = array_values($this->plugin->getArenaManager()->getArenas());
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arenas) : void{
            if(!is_int($data)){
                return;
            }
            $msg = $this->plugin->getMsg();
            $arena = $arenas[$data] ?? null;
            if($arena === null || !$player->hasPermission('bedwars.admin')){
                $this->openAdmin($player);
                return;
            }
            if($arena->startGame(true)){
                $msg->send($player, 'admin.started', ['arena' => $arena->getName()]);
            } else {
                $msg->send($player, 'admin.start-failed');
            }
            $this->openAdmin($player);
        });
        $form->setTitle($msg->text($player, 'admin.force-start'));
        foreach($arenas as $arena){
            $form->addButton($arena->getName() . "\n" . $arena->getState());
        }
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function openForceStop(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $arenas = array_values($this->plugin->getArenaManager()->getArenas());
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arenas) : void{
            if(!is_int($data)){
                return;
            }
            $msg = $this->plugin->getMsg();
            $arena = $arenas[$data] ?? null;
            if($arena === null || !$player->hasPermission('bedwars.admin')){
                $this->openAdmin($player);
                return;
            }
            $arena->forceStop();
            $msg->send($player, 'admin.stopped', ['arena' => $arena->getName()]);
            $this->openAdmin($player);
        });
        $form->setTitle($msg->text($player, 'admin.force-stop'));
        foreach($arenas as $arena){
            $form->addButton($arena->getName() . "\n" . $arena->getState());
        }
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function openResetStats(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $form = new CustomForm(function(Player $player, mixed $data) : void{
            if(!is_array($data) || !$player->hasPermission('bedwars.admin')){
                return;
            }
            $msg = $this->plugin->getMsg();
            $name = trim((string) ($data[0] ?? ''));
            if($name === ''){
                $msg->send($player, 'general.player-not-found');
                return;
            }
            $this->plugin->getStats()->reset($name);
            $msg->send($player, 'admin.stats-reset', ['player' => $name]);
            $this->openAdmin($player);
        });
        $form->setTitle($msg->text($player, 'admin.reset-stats'));
        $form->addInput($msg->text($player, 'admin.stats-player'));
        $player->sendForm($form);
    }
}
