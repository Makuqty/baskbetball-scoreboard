<?php
// api.php - improved and secure
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

mysqli_report(MYSQLI_REPORT_OFF);

$DB_HOST = "127.0.0.1";
$DB_USER = "root";
$DB_PASS = "";
$DB_NAME = "scoreboard_db";

$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($mysqli->connect_error) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'DB connection failed']);
    exit;
}

// helper
function json_exit($data) {
    echo json_encode($data);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?: [];

/* ========== ACTIONS ========== */

if ($action === 'get_state') {
    // teams
    $teams = [];
    $res = $mysqli->query("SELECT id, name, score, timeouts, wins, team_fouls FROM teams ORDER BY id ASC");
    while ($row = $res->fetch_assoc()) $teams[] = $row;
    // players
    $players = [];
    $res = $mysqli->query("SELECT id, team_id, name, points, rebounds, assists, fouls, technical_fouls, on_court FROM players ORDER BY id ASC");
    while ($row = $res->fetch_assoc()) $players[] = $row;

    json_exit(['success' => true, 'teams' => $teams, 'players' => $players]);
}

/* === add_player === */
if ($action === 'add_player' && $method === 'POST') {
    $name = trim($input['name'] ?? '');
    $team_id = intval($input['team_id'] ?? 0);
    $on_court = intval($input['on_court'] ?? 0);

    if ($name === '' || $team_id <= 0) json_exit(['success' => false, 'error' => 'Missing name or team_id']);

    $stmt = $mysqli->prepare("INSERT INTO players (team_id, name, points, rebounds, assists, fouls, technical_fouls, on_court) VALUES (?, ?, 0, 0, 0, 0, 0, ?)");
    if (!$stmt) {
        json_exit(['success' => false, 'error' => 'Prepare failed: ' . $mysqli->error]);
    }
    $stmt->bind_param('isi', $team_id, $name, $on_court);
    if ($stmt->execute()) {
        json_exit(['success' => true, 'player_id' => $mysqli->insert_id]);
    } else {
        json_exit(['success' => false, 'error' => 'Insert failed: ' . $stmt->error]);
    }
}

/* === remove_player === */
if ($action === 'remove_player' && $method === 'POST') {
    $player_id = intval($input['player_id'] ?? 0);
    if ($player_id <= 0) json_exit(['success' => false, 'error' => 'Missing player_id']);

    $stmt = $mysqli->prepare("DELETE FROM players WHERE id = ?");
    $stmt->bind_param('i', $player_id);
    if ($stmt->execute()) {
        json_exit(['success' => true]);
    } else {
        json_exit(['success' => false, 'error' => 'Delete failed']);
    }
}

/* === add_player_stat === */
if ($action === 'add_player_stat' && $method === 'POST') {
    $player_id = intval($input['player_id'] ?? 0);
    $stat = $input['stat'] ?? '';
    $amount = intval($input['value'] ?? 1);
    if ($player_id <= 0) json_exit(['success' => false, 'error' => 'Missing player_id']);
    $allowed = ['points','rebounds','assists','fouls','technical_fouls'];
    if (!in_array($stat, $allowed)) json_exit(['success' => false, 'error' => 'Invalid stat']);
    if ($amount === 0) json_exit(['success' => false, 'error' => 'Amount must be non-zero']);

    if ($stat === 'points') {
        $mysqli->begin_transaction();
        try {
            $stmt = $mysqli->prepare("SELECT team_id FROM players WHERE id = ?");
            $stmt->bind_param('i', $player_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $player = $res->fetch_assoc();
            if (!$player) { $mysqli->rollback(); json_exit(['success'=>false,'error'=>'Player not found']); }
            $team_id = intval($player['team_id']);

            $stmt = $mysqli->prepare("UPDATE players SET points = points + ? WHERE id = ?");
            $stmt->bind_param('ii', $amount, $player_id);
            $stmt->execute();

            $stmt = $mysqli->prepare("UPDATE teams SET score = score + ? WHERE id = ?");
            $stmt->bind_param('ii', $amount, $team_id);
            $stmt->execute();

            $mysqli->commit();
            json_exit(['success' => true]);
        } catch (Exception $e) {
            $mysqli->rollback();
            json_exit(['success' => false, 'error' => 'Transaction failed']);
        }
    } else {
        $stmt = $mysqli->prepare("UPDATE players SET `$stat` = `$stat` + ? WHERE id = ?");
        $stmt->bind_param('ii', $amount, $player_id);
        if ($stmt->execute()) json_exit(['success' => true]);
        else json_exit(['success' => false, 'error' => 'Update failed']);
    }
}

/* === add_points_team === */
if ($action === 'add_points_team' && $method === 'POST') {
    $team_id = intval($input['team_id'] ?? 0);
    $points = intval($input['points'] ?? 0);
    if ($team_id <= 0 || $points === 0) json_exit(['success' => false, 'error' => 'Invalid payload']);

    $stmt = $mysqli->prepare("UPDATE teams SET score = score + ? WHERE id = ?");
    $stmt->bind_param('ii', $points, $team_id);
    if ($stmt->execute()) json_exit(['success' => true]);
    else json_exit(['success' => false, 'error' => 'Update failed']);
}

/* === set_timeouts === */
if ($action === 'set_timeouts' && $method === 'POST') {
    $team_id = intval($input['team_id'] ?? 0);
    if ($team_id <= 0) json_exit(['success' => false, 'error' => 'Missing team_id']);

    if (isset($input['delta'])) {
        $delta = intval($input['delta']);
        $stmt = $mysqli->prepare("UPDATE teams SET timeouts = GREATEST(timeouts + ?, 0) WHERE id = ?");
        $stmt->bind_param('ii', $delta, $team_id);
        if ($stmt->execute()) json_exit(['success' => true]);
        else json_exit(['success' => false, 'error' => 'Update failed']);
    } elseif (isset($input['timeouts'])) {
        $timeouts = intval($input['timeouts']);
        if ($timeouts < 0) $timeouts = 0;
        $stmt = $mysqli->prepare("UPDATE teams SET timeouts = ? WHERE id = ?");
        $stmt->bind_param('ii', $timeouts, $team_id);
        if ($stmt->execute()) json_exit(['success' => true]);
        else json_exit(['success' => false, 'error' => 'Update failed']);
    } else {
        json_exit(['success' => false, 'error' => 'Missing delta or timeouts']);
    }
}

/* === reset_scoreboard === */
if ($action === 'reset_scoreboard' && $method === 'POST') {
    $mysqli->query("UPDATE teams SET score = 0, timeouts = 7, team_fouls = 0");
    $mysqli->query("UPDATE players SET points = 0, rebounds = 0, assists = 0, fouls = 0, technical_fouls = 0, on_court = 0");
    $mysqli->query("UPDATE game_state SET game_seconds = 720, shot_seconds = 24, timer_running = 0, shot_running = 0, quarter = 'Q1'");
    json_exit(['success' => true]);
}

/* === finish_game === */
if ($action === 'finish_game' && $method === 'POST') {
    $teams = [];
    $res = $mysqli->query("SELECT id, name, score, wins FROM teams ORDER BY id ASC");
    while ($row = $res->fetch_assoc()) $teams[] = $row;

    if (count($teams) < 2) json_exit(['success' => false, 'error' => 'Not enough teams']);

    $teamA = $teams[0];
    $teamB = $teams[1];
    $winner_id = null;
    $winner_name = null;

    if ($teamA['score'] > $teamB['score']) {
        $winner_id = $teamA['id'];
        $winner_name = $teamA['name'];
    } elseif ($teamB['score'] > $teamA['score']) {
        $winner_id = $teamB['id'];
        $winner_name = $teamB['name'];
    }

    if ($winner_id !== null) {
        $stmt = $mysqli->prepare("UPDATE teams SET wins = wins + 1 WHERE id = ?");
        $stmt->bind_param('i', $winner_id);
        if (!$stmt->execute()) json_exit(['success' => false, 'error' => 'Failed to update wins']);
    }

    // Reset scores & players for new game
    $mysqli->query("UPDATE teams SET score = 0, timeouts = 7, team_fouls = 0");
    $mysqli->query("UPDATE players SET points = 0, rebounds = 0, assists = 0, fouls = 0, technical_fouls = 0, on_court = 0");

    json_exit([
        'success' => true,
        'winner_id' => $winner_id,
        'winner_name' => $winner_name,
        'message' => $winner_name ? "$winner_name wins the game!" : "The game ended in a tie!"
    ]);
}

/* === add_team_foul === */
if ($action === 'add_team_foul' && $method === 'POST') {
    $team_id = intval($input['team_id'] ?? 0);
    $quarter = $input['quarter'] ?? 'Q1';
    if ($team_id <= 0) json_exit(['success' => false, 'error' => 'Missing team_id']);

    $stmt = $mysqli->prepare("UPDATE teams SET team_fouls = team_fouls + 1 WHERE id = ?");
    $stmt->bind_param('i', $team_id);
    if ($stmt->execute()) json_exit(['success' => true]);
    else json_exit(['success' => false, 'error' => 'Update failed']);
}

/* === toggle_player_court === */
if ($action === 'toggle_player_court' && $method === 'POST') {
    $player_id = intval($input['player_id'] ?? 0);
    if ($player_id <= 0) json_exit(['success' => false, 'error' => 'Missing player_id']);

    $stmt = $mysqli->prepare("UPDATE players SET on_court = 1 - on_court WHERE id = ?");
    $stmt->bind_param('i', $player_id);
    if ($stmt->execute()) json_exit(['success' => true]);
    else json_exit(['success' => false, 'error' => 'Update failed']);
}

/* === reset_quarter_fouls === */
if ($action === 'reset_quarter_fouls' && $method === 'POST') {
    $mysqli->query("UPDATE teams SET team_fouls = 0");
    json_exit(['success' => true]);
}

/* === clear_all_players === */
if ($action === 'clear_all_players' && $method === 'POST') {
    $mysqli->query("DELETE FROM players");
    json_exit(['success' => true]);
}

/* === update_team_name === */
if ($action === 'update_team_name' && $method === 'POST') {
    $team_id = intval($input['team_id'] ?? 0);
    $name = trim($input['name'] ?? '');
    if ($team_id <= 0 || $name === '') json_exit(['success' => false, 'error' => 'Missing team_id or name']);

    $stmt = $mysqli->prepare("UPDATE teams SET name = ? WHERE id = ?");
    if (!$stmt) {
        json_exit(['success' => false, 'error' => 'Prepare failed: ' . $mysqli->error]);
    }
    $stmt->bind_param('si', $name, $team_id);
    if ($stmt->execute()) json_exit(['success' => true]);
    else json_exit(['success' => false, 'error' => 'Update failed: ' . $stmt->error]);
}

/* === save_team_template === */
if ($action === 'save_team_template' && $method === 'POST') {
    $team_id = intval($input['team_id'] ?? 0);
    if ($team_id <= 0) json_exit(['success' => false, 'error' => 'Missing team_id']);
    
    // Get team name
    $stmt = $mysqli->prepare("SELECT name FROM teams WHERE id = ?");
    if (!$stmt) json_exit(['success' => false, 'error' => 'Prepare failed: ' . $mysqli->error]);
    $stmt->bind_param('i', $team_id);
    if (!$stmt->execute()) json_exit(['success' => false, 'error' => 'Execute failed: ' . $stmt->error]);
    $team_result = $stmt->get_result();
    $team_data = $team_result->fetch_assoc();
    
    if (!$team_data || $team_data['name'] === '') {
        json_exit(['success' => false, 'error' => 'Team not found or empty name']);
    }
    
    if ($team_data['name'] === 'Team A' || $team_data['name'] === 'Team B') {
        json_exit(['success' => false, 'error' => 'Please enter a custom team name first. Current name: ' . $team_data['name']]);
    }
    
    $team_name = $team_data['name'];
    
    // Save or update team template
    $stmt = $mysqli->prepare("INSERT INTO teams_templates (name) VALUES (?) ON DUPLICATE KEY UPDATE name = VALUES(name)");
    if (!$stmt) json_exit(['success' => false, 'error' => 'Template prepare failed: ' . $mysqli->error]);
    $stmt->bind_param('s', $team_name);
    if (!$stmt->execute()) json_exit(['success' => false, 'error' => 'Template insert failed: ' . $stmt->error]);
    
    // Get template ID
    $stmt = $mysqli->prepare("SELECT id FROM teams_templates WHERE name = ?");
    if (!$stmt) json_exit(['success' => false, 'error' => 'Template select prepare failed: ' . $mysqli->error]);
    $stmt->bind_param('s', $team_name);
    if (!$stmt->execute()) json_exit(['success' => false, 'error' => 'Template select failed: ' . $stmt->error]);
    $template_result = $stmt->get_result();
    $template_data = $template_result->fetch_assoc();
    
    if (!$template_data) json_exit(['success' => false, 'error' => 'Template not found after insert']);
    $template_id = $template_data['id'];
    
    // Clear existing template players
    $stmt = $mysqli->prepare("DELETE FROM players_templates WHERE template_id = ?");
    if (!$stmt) json_exit(['success' => false, 'error' => 'Delete prepare failed: ' . $mysqli->error]);
    $stmt->bind_param('i', $template_id);
    if (!$stmt->execute()) json_exit(['success' => false, 'error' => 'Delete failed: ' . $stmt->error]);
    
    // Save current players to template
    $stmt = $mysqli->prepare("SELECT name, on_court FROM players WHERE team_id = ?");
    if (!$stmt) json_exit(['success' => false, 'error' => 'Players select prepare failed: ' . $mysqli->error]);
    $stmt->bind_param('i', $team_id);
    if (!$stmt->execute()) json_exit(['success' => false, 'error' => 'Players select failed: ' . $stmt->error]);
    $players_result = $stmt->get_result();
    
    while ($player = $players_result->fetch_assoc()) {
        $stmt2 = $mysqli->prepare("INSERT INTO players_templates (template_id, name, on_court) VALUES (?, ?, ?)");
        if (!$stmt2) json_exit(['success' => false, 'error' => 'Player insert prepare failed: ' . $mysqli->error]);
        $stmt2->bind_param('isi', $template_id, $player['name'], $player['on_court']);
        if (!$stmt2->execute()) json_exit(['success' => false, 'error' => 'Player insert failed: ' . $stmt2->error]);
    }
    
    json_exit(['success' => true]);
}

/* === get_saved_teams === */
if ($action === 'get_saved_teams') {
    $teams = [];
    $res = $mysqli->query("SELECT name FROM teams_templates ORDER BY name");
    while ($row = $res->fetch_assoc()) $teams[] = $row['name'];
    json_exit(['success' => true, 'teams' => $teams]);
}

/* === load_team === */
if ($action === 'load_team' && $method === 'POST') {
    $team_name = trim($input['team_name'] ?? '');
    $target_slot = $input['target_slot'] ?? 'A';
    if ($team_name === '') json_exit(['success' => false, 'error' => 'Missing team_name']);
    
    $target_team_id = $target_slot === 'A' ? 1 : 2;
    
    // Get template data
    $stmt = $mysqli->prepare("SELECT id FROM teams_templates WHERE name = ?");
    $stmt->bind_param('s', $team_name);
    $stmt->execute();
    $template_result = $stmt->get_result();
    $template_data = $template_result->fetch_assoc();
    
    if (!$template_data) json_exit(['success' => false, 'error' => 'Team template not found']);
    
    // Get template players
    $stmt = $mysqli->prepare("SELECT name, on_court FROM players_templates WHERE template_id = ?");
    $stmt->bind_param('i', $template_data['id']);
    $stmt->execute();
    $players_result = $stmt->get_result();
    $players_data = [];
    while ($row = $players_result->fetch_assoc()) $players_data[] = $row;
    
    // Update target team name
    $stmt = $mysqli->prepare("UPDATE teams SET name = ? WHERE id = ?");
    $stmt->bind_param('si', $team_name, $target_team_id);
    $stmt->execute();
    
    // Clear existing players for target team
    $stmt = $mysqli->prepare("DELETE FROM players WHERE team_id = ?");
    $stmt->bind_param('i', $target_team_id);
    $stmt->execute();
    
    // Add template players to target team
    foreach ($players_data as $player) {
        $stmt = $mysqli->prepare("INSERT INTO players (team_id, name, points, rebounds, assists, fouls, technical_fouls, on_court) VALUES (?, ?, 0, 0, 0, 0, 0, ?)");
        $stmt->bind_param('isi', $target_team_id, $player['name'], $player['on_court']);
        $stmt->execute();
    }
    
    json_exit(['success' => true]);
}

/* unknown action */
json_exit(['success' => false, 'error' => 'Invalid action']);
?>
