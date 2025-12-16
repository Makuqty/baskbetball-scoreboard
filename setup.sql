SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

DROP DATABASE IF EXISTS scoreboard_db;
CREATE DATABASE scoreboard_db;
USE scoreboard_db;

CREATE TABLE teams (
  id int(11) NOT NULL AUTO_INCREMENT,
  name varchar(50) NOT NULL,
  score int(11) DEFAULT 0,
  timeouts int(11) DEFAULT 7,
  wins int(11) DEFAULT 0,
  team_fouls int(11) DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE players (
  id int(11) NOT NULL AUTO_INCREMENT,
  team_id int(11) NOT NULL,
  name varchar(50) NOT NULL,
  points int(11) DEFAULT 0,
  rebounds int(11) DEFAULT 0,
  assists int(11) DEFAULT 0,
  fouls int(11) DEFAULT 0,
  technical_fouls int(11) DEFAULT 0,
  on_court tinyint(4) DEFAULT 0,
  PRIMARY KEY (id),
  KEY team_id (team_id),
  FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE game_state (
  id int(11) NOT NULL AUTO_INCREMENT,
  game_seconds int(11) DEFAULT 720,
  shot_seconds int(11) DEFAULT 24,
  timer_running tinyint(4) DEFAULT 0,
  shot_running tinyint(4) DEFAULT 0,
  quarter varchar(10) DEFAULT 'Q1',
  possession_arrow int(11) DEFAULT 1,
  bonus_team_a tinyint(4) DEFAULT 0,
  bonus_team_b tinyint(4) DEFAULT 0,
  timeout_duration int(11) DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE team_fouls (
  id int(11) NOT NULL AUTO_INCREMENT,
  team_id int(11) NOT NULL,
  quarter varchar(10) NOT NULL,
  fouls int(11) DEFAULT 0,
  PRIMARY KEY (id),
  FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE game_events (
  id int(11) NOT NULL AUTO_INCREMENT,
  event_type varchar(50) NOT NULL,
  team_id int(11),
  player_id int(11),
  description text,
  game_time varchar(10),
  timestamp datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE teams_templates (
  id int(11) NOT NULL AUTO_INCREMENT,
  name varchar(50) NOT NULL,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY unique_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE players_templates (
  id int(11) NOT NULL AUTO_INCREMENT,
  template_id int(11) NOT NULL,
  name varchar(50) NOT NULL,
  on_court tinyint(4) DEFAULT 0,
  PRIMARY KEY (id),
  FOREIGN KEY (template_id) REFERENCES teams_templates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;



INSERT INTO teams (id, name, score, timeouts, wins, team_fouls) VALUES 
(1, 'Team A', 0, 7, 0, 0),
(2, 'Team B', 0, 7, 0, 0);

INSERT INTO game_state (game_seconds, shot_seconds, timer_running, shot_running, quarter, possession_arrow, bonus_team_a, bonus_team_b, timeout_duration) VALUES 
(720, 24, 0, 0, 'Q1', 1, 0, 0, 0);

INSERT INTO team_fouls (team_id, quarter, fouls) VALUES 
(1, 'Q1', 0), (2, 'Q1', 0),
(1, 'Q2', 0), (2, 'Q2', 0),
(1, 'Q3', 0), (2, 'Q3', 0),
(1, 'Q4', 0), (2, 'Q4', 0);

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;