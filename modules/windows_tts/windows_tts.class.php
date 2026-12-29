<?php
/**
 * Windows TTS
 * @package project
 * @author Wizard <sergejey@gmail.com>
 * @copyright http://majordomo.smartliving.ru/ (c)
 * @version 0.1 (wizard, 13:03:10 [Mar 13, 2016])
 */
if (!function_exists('windows_tts_text')) {
    function windows_tts_text($key, $default = '')
    {
        static $loaded = false;
        $requestedKey = $key;
        if (!$loaded) {
            $loaded = true;
            if (defined('ROOT')) {
                $lang = defined('SETTINGS_SITE_LANGUAGE') ? strtolower((string)SETTINGS_SITE_LANGUAGE) : '';
                if ($lang == 'ua') {
                    $lang = 'uk';
                }
                $prefix = ROOT . 'languages/windows_tts_';
                if ($lang != '' && file_exists($prefix . $lang . '.php')) {
                    include_once($prefix . $lang . '.php');
                }
                if (file_exists($prefix . 'default.php')) {
                    include_once($prefix . 'default.php');
                }
            }
        }
        $name = 'LANG_' . $requestedKey;
        return defined($name) ? constant($name) : $default;
    }
}
class windows_tts extends module
{
    /**
     * windows_tts
     *
     * Module class constructor
     *
     * @access private
     */
    function __construct()
    {
        $this->name            = "windows_tts";
        $this->title           = "Windows TTS";
        $this->module_category = "<#LANG_SECTION_APPLICATIONS#>";
        $this->checkInstalled();
    }

    /**
     * Localized module text with English fallback.
     *
     * @access public
     */
    function t($key, $default = '')
    {
        return windows_tts_text($key, $default);
    }
    
    /**
     * Saving module parameters
     * @param mixed $data
     * @return string
     * @access public
     */
    function saveParams($data = 0)
    {
        $p = array();
        
        if (isset($this->id))
            $p["id"] = $this->id;
        
        if (isset($this->view_mode))
            $p["view_mode"] = $this->view_mode;
        
        if (isset($this->edit_mode))
            $p["edit_mode"] = $this->edit_mode;
        
        if (isset($this->tab))
            $p["tab"] = $this->tab;
        
        return parent::saveParams($p);
    }
    
    /**
     * Getting module parameters from query string
     * @access public
     */
    function getParams()
    {
        global $id;
        global $mode;
        global $view_mode;
        global $edit_mode;
        global $tab;
        
        if (isset($id))
            $this->id = $id;
        
        if (isset($mode))
            $this->mode = $mode;
        
        if (isset($view_mode))
            $this->view_mode = $view_mode;
        
        if (isset($edit_mode))
            $this->edit_mode = $edit_mode;
        
        if (isset($tab))
            $this->tab = $tab;
    }
    
    /**
     * Run
     *
     * Description
     *
     * @access public
     */
    function run()
    {
        global $session;
        $out = array();
        
        if ($this->action == 'admin') {
            $this->admin($out);
        } else {
            $this->usual($out);
        }
        
        if (isset($this->owner->action))
            $out['PARENT_ACTION'] = $this->owner->action;
        
        if (isset($this->owner->name))
            $out['PARENT_NAME'] = $this->owner->name;
        
        $out['VIEW_MODE'] = $this->view_mode;
        $out['EDIT_MODE'] = $this->edit_mode;
        $out['MODE']      = $this->mode;
        $out['ACTION']    = $this->action;
        $this->data       = $out;
        $p                = new parser(DIR_TEMPLATES . $this->name . "/" . $this->name . ".html", $this->data, $this);
        $this->result     = $p->result;
    }
    
    /**
     * Module backend
     * @param mixed &$out
     * @access public
     */
    function admin(&$out)
    {
        $this->getConfig();
        $out['DISABLED'] = $this->config['DISABLED'];
        
        if ($this->view_mode == 'update_settings') {
            global $disabled;
            $this->config['DISABLED'] = $disabled;
            $this->saveConfig();
            
            subscribeToEvent($this->name, 'SAY');
            $this->redirect("?ok=1");
        }
        
        if ($_GET['ok'])
            $out['OK'] = 1;
        
        /*
        global $clean;
        
        if ($clean)
        {
        array_map("unlink", glob(ROOT . "cms/cached/voice/*_yandex.mp3"));
        $this->redirect("?ok=1");
        }
        */
    }
    
    /**
     * Module frontend
     * @param mixed $out
     * @access public
     */
    function usual(&$out)
    {
        $this->admin($out);
    }
    
    /**
     * Summary of processSubscription
     * @param mixed $event Event
     * @param mixed $details Event detail
     */
    function processSubscription($event, &$details)
    {
        $this->getConfig();
        
        if ($details['SOURCE']) {
            if (($event == 'SAY' OR $event == 'SAYTO' OR $event == 'SAYREPLY') AND !$this->config['DISABLED']) {
                DebMes(sprintf($this->t('WINDOWS_TTS_LOG_PROCESSING', 'Processing %s: %s'), $event, json_encode($details, JSON_UNESCAPED_UNICODE)), 'terminals');
                $message                    = $details['MESSAGE'];
                $level                      = $details['IMPORTANCE'];
                $mmd5                       = md5($message);
                $cached_filename            = ROOT . 'cms/cached/voice/sapi_' . $mmd5 . '.mp3';
                $details['CACHED_FILENAME'] = $cached_filename;
                $details['tts_engine']      = 'windows_tts';
                if (!file_exists($cached_filename)) {
                    $cmd = 'cscript ' . DOC_ROOT . '/rc/sapi_cache_only.js /md5:' . $mmd5 . ' ' . $message;
                    safe_exec($cmd, 1, $level, processSubscriptionsSafe('SAY_CACHED_READY', $details));
                } else {
                    processSubscriptions('SAY_CACHED_READY', $details);
                }
                $details['BREAK'] = true;
            }
            return true;
        }
        
        //DebMes('processing '.$event.': '.json_encode($details),'windows_tts');
        
        $level       = (int) $details['level'];
        $message     = $details['message'];
        $destination = $details['destination'];
        
        $mmd5            = md5($message);
        $cached_filename = ROOT . 'cms/cached/voice/sapi_' . $mmd5 . '.mp3';
        
        $on_complete = "if (file_exists('$cached_filename')) {
                            processSubscriptionsSafe('SAY_CACHED_READY', array(
                                'level' => $level,
                                'tts_engine' => 'windows_tts',
                                'filename' => '$cached_filename',
                                'destination' => '$destination',
                                'event' => '$event',
                                'message' => '$message',
                            ));
                        }";
        
        if ($event == 'SAY' && !$this->config['DISABLED'] && (!$details['ignoreVoice'])) {
            if ($level >= (int) getGlobal('minMsgLevel') && IsWindowsOS()) {
                //safe_exec('cscript ' . DOC_ROOT . '/rc/sapi.js ' . $message, 1, $level);
                if (file_exists($cached_filename)) {
                    //DebMes('playing '.$cached_filename,'windows_tts');
                    eval($on_complete);
                    playSound($cached_filename, 1, $level);
                } else {
                    $cmd = 'cscript ' . DOC_ROOT . '/rc/sapi.js /md5:' . $mmd5 . ' ' . $message;
                    //DebMes("Running: ".$cmd,'windows_tts');
                    safe_exec($cmd, 1, $level, $on_complete);
                }
                $details['ignoreVoice'] = 1;
            }
        } elseif ($event == 'SAYTO' || $event == 'ASK') {
            if (file_exists($cached_filename)) {
                eval($on_complete);
            } else {
                $cmd = 'cscript ' . DOC_ROOT . '/rc/sapi_cache_only.js /md5:' . $mmd5 . ' ' . $message;
                //DebMes("Running: ".$cmd,'windows_tts');
                safe_exec($cmd, 1, $level, $on_complete);
            }
        }
    }
    
    /**
     * Module installation routine
     * @param mixed $data
     * @access private
     */
    function install($data = '')
    {
        subscribeToEvent($this->name, 'SAY', '', 100);
        subscribeToEvent($this->name, 'SAYTO', '', 100);
        subscribeToEvent($this->name, 'ASK', '', 100);
        subscribeToEvent($this->name, 'SAYREPLY', '', 100);
        parent::install();
    }
    /**
     * Uninstall
     *
     * Module deinstallation routine
     *
     * @access private
     */
    function uninstall()
    {
        unsubscribeFromEvent($this->name, 'SAY');
        unsubscribeFromEvent($this->name, 'SAYTO');
        unsubscribeFromEvent($this->name, 'ASK');
        unsubscribeFromEvent($this->name, 'SAYREPLY');
        parent::uninstall();
    }
}
/*
 *
 * TW9kdWxlIGNyZWF0ZWQgTWFyIDEzLCAyMDE2IHVzaW5nIFNlcmdlIEouIHdpemFyZCAoQWN0aXZlVW5pdCBJbmMgd3d3LmFjdGl2ZXVuaXQuY29tKQ==
 *
 */
