plugin.loadLang();

plugin.config = {
    enabled: true,
    refreshMinutes: 15,
};

plugin.timerId = null;
plugin.buttonId = 'publictrafficlimitApply';

plugin.onLangLoaded = function() {
    if(!plugin.enabled)
        plugin.enabled = true;
    plugin.fetchConfig();
    plugin.ensureToolbarButton();
};

plugin.onRemove = function() {
    if(plugin.timerId)
    {
        clearInterval(plugin.timerId);
        plugin.timerId = null;
    }
};

plugin.ensureToolbarButton = function() {
    if(plugin.buttonCreated)
        return;
    if(!thePlugins.isInstalled('publictrafficlimit'))
        return;
    theWebUI.addButtonToToolbar(plugin.buttonId,
        theUILang['publictrafficlimit_MenuApply'],
        'theWebUI.publictrafficlimitApply()',
        'publictrafficlimit');
    plugin.buttonCreated = true;
};

plugin.fetchConfig = function() {
    if(!thePlugins.isInstalled('publictrafficlimit'))
        return;
    theWebUI.request('?action=publictrafficlimit&mode=config', [plugin, 'afterConfig']);
};

plugin.afterConfig = function(data) {
    if(!data)
        return;
    if(typeof data.enabled !== 'undefined')
        plugin.config.enabled = data.enabled ? true : false;
    if(typeof data.refreshMinutes !== 'undefined')
        plugin.config.refreshMinutes = parseInt(data.refreshMinutes, 10) || 0;
    if(plugin.timerId)
    {
        clearInterval(plugin.timerId);
        plugin.timerId = null;
    }
    if(plugin.config.enabled && plugin.config.refreshMinutes > 0)
    {
        plugin.timerId = setInterval(function(){
            plugin.applyLimits();
        }, plugin.config.refreshMinutes * 60000);
    }
};

plugin.applyLimits = function() {
    if(!thePlugins.isInstalled('publictrafficlimit'))
        return;
    if(!plugin.config.enabled)
    {
        log(theUILang['publictrafficlimit_StatusDisabled']);
        return;
    }
    theWebUI.request('?action=publictrafficlimit&mode=apply', [plugin, 'afterApply']);
    log(theUILang['publictrafficlimit_MenuBusy']);
};

theWebUI.publictrafficlimitApply = function() {
    if(thePlugins.isInstalled('publictrafficlimit'))
    {
        plugin.applyLimits();
    }
};

plugin.afterApply = function(data) {
    if(!data)
        return;
    if(data.success)
    {
        if(data.disabled)
        {
            log(theUILang['publictrafficlimit_StatusDisabled']);
            return;
        }
        log(sprintf(theUILang['publictrafficlimit_MenuDone'], data.publicLimited || 0, data.released || 0));
    }
    else if(data.error)
    {
        log(sprintf(theUILang['publictrafficlimit_MenuError'], data.error));
    }
};
