// w4os map board
// Version: 1.0.2
//
// A part of the map of the grid on the faces of a prim, as the helpers give it (blocks/map?format=jpg), and a touch on the map
// takes the avatar to the place touched, as the teleport method says: a carpet of the map, an orientation stele.
//
// Settings: the "Configuration" notecard of the prim (see map-board-configuration.txt), keys written as in the 2DO board
// (MAP_URL or mapUrl). A long touch of the owner (2 s) reads them again; a change of the notecard too.
// The map fills each active face once (no repeat); a touch is read on the texture, whatever the face and its rotation.
//
// OSSL: osGetNotecard, osSetDynamicTextureURLBlendFace; osTeleportAgent for the teleport method "teleport".

string configFile = "Configuration";

// Settings, from the Configuration notecard
string mapURL = "";             // the map block of the helpers: https://example.org/helpers/blocks/map
string origin = "";             // the bottom left corner: 1000,1000 or a region name
string center = "";             // or the middle: 1000.5,1000.5 or a region name
string size = "3x3";            // width x height, in regions
integer resolution = 128;       // pixels by region
integer borders = FALSE;        // a line around each region
string teleportMethod = "dialog"; // dialog | map | teleport | none
string gridURI = "";            // host:port of the grid of the map, when it is not this one (hypergrid)
list activeSides = [ALL_SIDES];
float refreshDelay = 86400;     // seconds between two loads of the map

// The area shown, in regions from the bottom left, and its regions (x, y, width, height, name), from the helpers
float areaX;
float areaY;
float areaW;
float areaH;
list regions = [];

key areaRequest;
integer channel;
integer listenHandle;
float touchStarted;
list avatarDestinations = [];

integer boolean(string val)
{
    val = llToUpper(val);
    return val == "TRUE" || val == "YES" || val == "ON" || (integer)val == TRUE;
}

getConfig()
{
    if (llGetInventoryType(configFile) != INVENTORY_NOTECARD) return;
    list lines = llParseString2List(osGetNotecard(configFile), ["\n"], []);
    integer i;
    for (i = 0; i < llGetListLength(lines); i++) {
        string line = llStringTrim(llList2String(lines, i), STRING_TRIM);
        if (line != "" && llGetSubString(line, 0, 0) != "#" && llGetSubString(line, 0, 1) != "//") {
            list parse = llParseStringKeepNulls(line, ["="], []);
            // Keys in any case, with or without underscores; values may hold "="
            string var = llToLower(llDumpList2String(llParseString2List(llStringTrim(llList2String(parse, 0), STRING_TRIM), ["_"], []), ""));
            string val = llStringTrim(llDumpList2String(llList2List(parse, 1, -1), "="), STRING_TRIM);
            if (var == "mapurl") mapURL = val;
            else if (var == "origin") origin = val;
            else if (var == "center") center = val;
            else if (var == "size" && val != "") size = val;
            else if (var == "resolution" && val != "") resolution = (integer)val;
            else if (var == "borders") borders = boolean(val);
            else if (var == "teleportmethod" && val != "") teleportMethod = llToLower(val);
            else if (var == "griduri") gridURI = val;
            else if (var == "refreshdelay" && val != "") refreshDelay = (float)val;
            else if (var == "activesides" && val != "") {
                list sides = llParseString2List(val, [",", "]", "[", " "], []);
                activeSides = [];
                integer s;
                for (s = 0; s < llGetListLength(sides); ++s) activeSides += [llList2Integer(sides, s)];
            }
        }
    }
}

// The address of the map for a format, its area in it
string mapAddress(string format)
{
    string place = "origin=" + llEscapeURL(origin);
    if (center != "") place = "center=" + llEscapeURL(center);
    string separator = "?";
    if (llSubStringIndex(mapURL, "?") != -1) separator = "&";
    return mapURL + separator + "format=" + format + "&" + place + "&size=" + llEscapeURL(size)
        + "&resolution=" + (string)resolution + "&borders=" + (string)borders;
}

refresh()
{
    if (mapURL == "" || (origin == "" && center == "")) {
        llOwnerSay("Set MAP_URL, and ORIGIN or CENTER, in the " + configFile + " notecard.");
        return;
    }
    integer i;
    for (i = 0; i < llGetListLength(activeSides); i++) {
        osSetDynamicTextureURLBlendFace("", "image", mapAddress("jpg"), "", FALSE, 2, 0, 255, llList2Integer(activeSides, i));
    }
    areaRequest = llHTTPRequest(mapAddress("text"), [HTTP_BODY_MAXLENGTH, 16384], "");
}

// Where a touch on the texture of the map is (its u and v, from the bottom left), in regions from the bottom left, and the region
// there: [name, x, y] (x and y in the region, in meters), empty in the sea
list placeAt(vector uv)
{
    float x = areaX + (uv.x - llFloor(uv.x)) * areaW;
    float y = areaY + (uv.y - llFloor(uv.y)) * areaH;
    integer i;
    for (i = 0; i < llGetListLength(regions); i += 5) {
        float rx = llList2Float(regions, i);
        float ry = llList2Float(regions, i + 1);
        if (x >= rx && x < rx + llList2Float(regions, i + 2) && y >= ry && y < ry + llList2Float(regions, i + 3)) {
            return [llList2String(regions, i + 4), (x - rx) * 256.0, (y - ry) * 256.0];
        }
    }
    return [];
}

// A destination as the teleport functions take it: the region, on another grid with its address
string destination(string region)
{
    if (gridURI != "") return gridURI + ":" + region;
    return region;
}

teleportAvatar(key avatar, string region, vector landing)
{
    // Below the ground, the simulator sets the avatar on it
    osTeleportAgent(avatar, destination(region), landing, <1.0, 1.0, 0.0>);
}

// The world map at the place: only from a touch (OpenSim ignores llMapDestination elsewhere)
teleportMap(string region, vector landing)
{
    llMapDestination(destination(region), landing, ZERO_VECTOR);
}

// A link to the place on the world map, sent to the avatar alone as an instant message (shown even with the chat closed): what
// the Map button of the dialog gives
mapLink(key avatar, string region, vector landing)
{
    string place = llEscapeURL(region) + "/" + (string)llRound(landing.x) + "/" + (string)llRound(landing.y) + "/" + (string)llRound(landing.z);
    string link = "secondlife:///app/worldmap/" + place;
    if (gridURI != "") link = "hop://" + gridURI + "/" + place;
    llInstantMessage(avatar, region + " on the map: " + link);
}

default
{
    state_entry()
    {
        channel = -1 - (integer)llFrand(1000000000);
        getConfig();
        refresh();
        llSetTimerEvent(refreshDelay);
    }

    changed(integer change)
    {
        if (change & (CHANGED_INVENTORY | CHANGED_OWNER | CHANGED_REGION_START)) llResetScript();
    }

    timer()
    {
        refresh();
        if (listenHandle) {
            llListenRemove(listenHandle);
            listenHandle = 0;
            avatarDestinations = [];
        }
    }

    http_response(key request, integer status, list meta, string body)
    {
        if (request != areaRequest) return;
        if (status != 200) {
            llOwnerSay("The map answered " + (string)status + ": " + llStringTrim(body, STRING_TRIM));
            return;
        }
        regions = [];
        list lines = llParseString2List(body, ["\n"], []);
        integer i;
        for (i = 0; i < llGetListLength(lines); i++) {
            list values = llParseStringKeepNulls(llList2String(lines, i), [","], []);
            string kind = llList2String(values, 0);
            if (kind == "area") {
                areaX = llList2Float(values, 1);
                areaY = llList2Float(values, 2);
                areaW = llList2Float(values, 3);
                areaH = llList2Float(values, 4);
            } else if (kind == "region") {
                regions += [llList2Float(values, 1), llList2Float(values, 2), llList2Float(values, 3), llList2Float(values, 4),
                    llDumpList2String(llList2List(values, 5, -1), ",")];
            }
        }
    }

    touch_start(integer count)
    {
        touchStarted = llGetTime();
    }

    touch_end(integer count)
    {
        key avatar = llDetectedKey(0);
        if (avatar == llGetOwner() && llGetTime() - touchStarted > 2) {
            llOwnerSay("Reading the settings again.");
            llResetScript();
        }
        if (teleportMethod == "none" || areaW == 0.0) return;
        if (llDetectedLinkNumber(0) != llGetLinkNumber()) return;
        vector uv = llDetectedTouchUV(0);
        if (uv == TOUCH_INVALID_TEXCOORD) return;
        if (llList2Integer(activeSides, 0) != ALL_SIDES && llListFindList(activeSides, [llDetectedTouchFace(0)]) == -1) return;

        list place = placeAt(uv);
        if (place == []) {
            llRegionSayTo(avatar, 0, "No region there.");
            return;
        }
        string region = llList2String(place, 0);
        vector landing = <llList2Float(place, 1), llList2Float(place, 2), 0.0>;
        if (teleportMethod == "teleport") {
            teleportAvatar(avatar, region, landing);
        } else if (teleportMethod == "map") {
            teleportMap(region, landing);
        } else {
            integer found = llListFindList(avatarDestinations, [avatar]);
            if (found != -1) avatarDestinations = llDeleteSubList(avatarDestinations, found, found + 2);
            avatarDestinations += [avatar, region, landing];
            llDialog(avatar, "\n" + region + " (" + (string)llRound(landing.x) + ", " + (string)llRound(landing.y) + ")\n",
                ["Teleport", "Map", "Cancel"], channel);
            if (!listenHandle) listenHandle = llListen(channel, "", NULL_KEY, "");
        }
    }

    listen(integer chan, string name, key avatar, string message)
    {
        integer found = llListFindList(avatarDestinations, [avatar]);
        if (found == -1) return;
        string region = llList2String(avatarDestinations, found + 1);
        vector landing = llList2Vector(avatarDestinations, found + 2);
        avatarDestinations = llDeleteSubList(avatarDestinations, found, found + 2);
        if (message == "Teleport") teleportAvatar(avatar, region, landing);
        else if (message == "Map") mapLink(avatar, region, landing);
    }
}
