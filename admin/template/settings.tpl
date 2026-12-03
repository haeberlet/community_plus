{combine_script id='common' load='footer' path='admin/themes/default/js/common.js'}
{combine_css path=$COMMUNITY_PLUS_CSS}

<p class="community-plus-lead">{'Settings for all albums. Owners of an album and admins give roles at single albums in the gallery, under "Rights".'|translate}</p>

<form method="post" action="{$F_ACTION}" class="properties" id="communityPlusSettings">

<div id="configContent">

  <fieldset class="no-border">
    <legend>{'Home albums'|translate}</legend>
    <ul>
      <li>
        <label class="switch">
          <input type="checkbox" name="home_albums" id="communityPlusHome"{if $community_plus.home_albums} checked="checked"{/if}>
          <span class="slider round"></span>
        </label>
        <label for="communityPlusHome">{'Every member gets an album of his own'|translate}</label>
        <span class="community-plus-hint community-plus-hint-block">{'It is created at the first sign-in; the member is its owner. Switching off or narrowing leaves existing home albums unchanged.'|translate}</span>
      </li>
      <li class="community-plus-home-detail">
        <label for="communityPlusParent"><strong>{'Location'|translate}</strong></label>
        <select name="home_parent" id="communityPlusParent">
{foreach from=$COMMUNITY_PLUS_ALBUMS item=label key=id}
          <option value="{$id}"{if $community_plus.home_parent == $id} selected="selected"{/if}>{$label}</option>
{/foreach}
        </select>
      </li>
      <li class="community-plus-home-detail">
        <strong>{'For'|translate}</strong>
        <label class="community-plus-radio"><input type="radio" name="home_for" value="all"{if $community_plus.home_for == 'all'} checked="checked"{/if}> {'all registered users'|translate}</label>
        <label class="community-plus-radio"><input type="radio" name="home_for" value="groups"{if $community_plus.home_for == 'groups'} checked="checked"{/if}> {'only these groups'|translate}</label>
        <div class="community-plus-groups">
{foreach from=$COMMUNITY_PLUS_GROUPS item=name key=id}
          <label><input type="checkbox" name="home_groups[]" value="{$id}"{if $id|in_array:$community_plus.home_groups} checked="checked"{/if}> {$name}</label>
{foreachelse}
          <span class="community-plus-hint">{'There are no groups.'|translate}</span>
{/foreach}
        </div>
      </li>
    </ul>
  </fieldset>

  <fieldset class="no-border">
    <legend>{'Rights'|translate}</legend>
    <ul>
      <li>
        <label class="switch">
          <input type="checkbox" name="group_members_visible" id="communityPlusGroupMembers"{if $community_plus.group_members_visible} checked="checked"{/if}>
          <span class="slider round"></span>
        </label>
        <label for="communityPlusGroupMembers">{'Members see who belongs to a group'|translate}</label>
        <span class="community-plus-hint community-plus-hint-block">{'Groups can then be opened in "Rights" and "View rights" to show their members. Admins always see them; everybody sees whether he belongs to a group himself.'|translate}</span>
      </li>
    </ul>
  </fieldset>

  <fieldset class="no-border">
    <legend>{'Trash'|translate}</legend>
    <ul>
      <li>
        <label>{'Deleted photos stay'|translate}
          <input type="number" name="trash_days" min="1" max="365" step="1" value="{$community_plus.trash_days}">
          {'days, then they are deleted for good.'|translate}
        </label>
      </li>
    </ul>
  </fieldset>

{if $COMMUNITY_PLUS_IMPORT}
  <fieldset class="no-border">
    <legend>{'Takeover from Community'|translate}</legend>
  {if isset($COMMUNITY_PLUS_IMPORT.done)}
    <p class="community-plus-status community-plus-ok">{'Taken over: %d home albums, %d roles.'|translate:$COMMUNITY_PLUS_IMPORT.done.homes:$COMMUNITY_PLUS_IMPORT.done.roles}</p>
  {/if}
  {if $COMMUNITY_PLUS_IMPORT.imported_on}
    <p class="community-plus-status community-plus-hintbox">{'Taken over on %s. Recommendation: deactivate Community now. Two systems of rights side by side are hard to follow.'|translate:$COMMUNITY_PLUS_IMPORT.imported_on} <a href="admin.php?page=plugins">{'Go to the plugins'|translate}</a></p>
  {/if}
  {if $COMMUNITY_PLUS_IMPORT.step == 'start'}
    <p>{'Community has %d user albums and %d upload permissions. The takeover creates home albums and roles from them; Community itself stays unchanged.'|translate:$COMMUNITY_PLUS_IMPORT.user_albums:$COMMUNITY_PLUS_IMPORT.permissions}</p>
    <p><button class="buttonLike" type="submit" name="import_preview">{'Preview'|translate}</button></p>
  {else}
    <table class="community-plus-preview">
      <thead><tr><th>{'In Community'|translate}</th><th>{'In Community Plus'|translate}</th><th>{'Result'|translate}</th></tr></thead>
      <tbody>
    {foreach from=$COMMUNITY_PLUS_IMPORT.rows item=row}
        <tr>
          <td>{$row.community}</td>
          <td>{$row.plus}{foreach from=$row.notes item=note}<small>{$note}</small>{/foreach}</td>
          <td><span class="community-plus-tag community-plus-tag-{$row.status}">{$row.label}</span></td>
        </tr>
    {/foreach}
      </tbody>
    </table>
    <p><button class="buttonLike" type="submit" name="import_run">{if $COMMUNITY_PLUS_IMPORT.imported_on}{'Take over again'|translate}{else}{'Take over'|translate}{/if}</button>
    {if $COMMUNITY_PLUS_IMPORT.imported_on}<span class="community-plus-hint">{'What was taken over before stays as it is.'|translate}</span>{/if}</p>
  {/if}
  </fieldset>
{/if}

</div>

<div class="savebar-footer">
  <div class="savebar-footer-start">
  </div>
  <div class="savebar-footer-end">
{if isset($save_success)}
    <div class="savebar-footer-block">
      <div class="badge info-message">
        <i class="icon-ok"></i>{$save_success}
      </div>
    </div>
{/if}
    <div class="savebar-footer-block community-plus-dirty" hidden>{'Unsaved changes'|translate}</div>
    <div class="savebar-footer-block">
      <button class="buttonLike" type="submit" name="submit" id="communityPlusSave" disabled><i class="icon-floppy"></i> {'Save Settings'|translate}</button>
    </div>
  </div>
  <input type="hidden" name="pwg_token" value="{$PWG_TOKEN}">
</div>

</form>

{footer_script}
(function () {
  var form = document.getElementById('communityPlusSettings');
  var save = document.getElementById('communityPlusSave');
  var dirtyNote = form.querySelector('.community-plus-dirty');
  var home = document.getElementById('communityPlusHome');
  var dirty = false, submitting = false;

  function details() {
    form.querySelectorAll('.community-plus-home-detail').forEach(function (el) {
      el.classList.toggle('community-plus-off', !home.checked);
    });
    var groups = form.querySelector('input[name="home_for"][value="groups"]').checked;
    form.querySelector('.community-plus-groups').hidden = !groups;
  }
  function markDirty(e) {
    if (e.target.closest('.community-plus-preview')) { return; }
    dirty = true;
    save.disabled = false;
    dirtyNote.hidden = false;
    details();
  }
  form.addEventListener('change', markDirty);
  form.addEventListener('input', markDirty);
  form.addEventListener('submit', function () { submitting = true; });
  window.addEventListener('beforeunload', function (e) {
    if (dirty && !submitting) { e.preventDefault(); e.returnValue = ''; }
  });
  details();
})();
{/footer_script}
