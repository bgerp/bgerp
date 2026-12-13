<?php

/** Entry point for /v/<publication token>/<display name>. */
class v_Index extends core_BaseClass
{
    // The router reads the display name as an id before dispatching the action.
    public function unprotectId($name)
    {
        return null;
    }

    public function action_($act)
    {
        proofview_Viewer::openLink($act);
    }
}
