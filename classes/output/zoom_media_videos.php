<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_mymedia\output;

use DateTimeImmutable;
use DateTimeZone;
class zoom_media_videos implements \renderable, \templatable {
    private $response;

    private $useremail;

    public function __construct($response, $useremail) {
        $this->response = $response;
        $this->useremail = $useremail;
    }

    public function export_for_template(\core\output\renderer_base $output) {
		global $CFG,$DB;
        $data = new \stdClass();

        $data->next_page_token = $this->response['next_page_token'];
        $data->total_records = $this->response['total_records'];
        $data->videos = [];
        foreach ($this->response['videos'] as $key => $video) {
            $video['friendlyduration'] = self::get_friendly_duration($video['duration']);
            $video['createdrelative'] = self::get_relative_time($video['created_time']);
            $video['modifiedrelative'] = self::get_relative_time($video['modified_time']);
            $video['sharescope'] = self::get_share_scope($video['share_scope']);
            $video['sharescope_help'] = $video['share_scope'] ? get_string($video['sharescope'], 'local_mymedia') : '';
            $video['ownership'] = self::get_video_ownership($this->useremail, $video['owner_email']);
			//$video['origin'] = self::get_video_source($video['video_id']);
			$video['ownershipscope'] = self::get_video_ownership_ico($this->useremail, $video['owner_email']);
			
			$krecord = $DB->get_record('ur_kaltura_zoom', ['clip_id' => $video['video_id']]);
			
			$video['video_desc'] = self::limit_text($video['description'],18);//.print_r($video,1);
			
			error_log('Zoom desc: '.$video['video_desc']);
			
			if ($krecord) {
				$video['origin'] = 'KM';
				$video['kalturainfo'] = true;
				
				$video['kplays'] = $krecord->plays;
				
				$yqr_tz = new DateTimeZone('America/Regina');
				
				// 0 = never played on Kaltura (and videos migrated from My Media have
				// no play history), not 1 January 1970.
				if (!empty($krecord->lastplayed)) {
					$video['klastplayed'] = date('M j Y, g:i A',$krecord->lastplayed);
					$video['klastplayed_friendly'] = self::get_relative_time(date('Y-m-d\TH:i:s\Z',$krecord->lastplayed));
				} else {
					$video['klastplayed'] = '';
					$video['klastplayed_friendly'] = get_string('never');
				}
				
				$video['kcreated'] = date('M j Y, g:i A',$krecord->created);
				$video['kcreated_friendly'] = self::get_relative_time(date('Y-m-d\TH:i:s\Z',$krecord->created));
				
				if (!empty($krecord->categories)) {
					
					preg_match('/([0-9]+)/', $krecord->categories, $matches);
					
					$coursecats = [];
					
					foreach ($matches as $match) {
						
						$catcourse = $DB->get_record('course', ['id' => $match]);
						$courselink = isset($catcourse)&&!empty($catcourse->shortname) ? $catcourse->shortname : 'Invalid  Course ID - '.$match ; 
						$coursecats[$match] = '<a href="'.$CFG->wwwroot.'/course/view.php?id='.$match.'" target="_top" title="'.(str_contains($courselink, 'Invalid')?'Missing course':'Visit the course').'">'.$courselink.'</a>';
					}
					
					$course_links = implode('<br>',$coursecats);//print_r($matches,1);
					
				} else {
					$course_links = "";//print_r($krecord->categories,1);
				}
				
				$video['kcourses'] = $course_links;
				
			} else {
				$video['kalturainfo'] = false;
				$video['origin'] = 'ZM';
			}
			
			//error_log('ZVM VIDEO:'.print_r($video,1));
            $data->videos[] = $video;
        }

        return $data;
    }

    /**
     * Human-readable video duration.
     * @param mixed $duration_milliseconds Video duration in milliseconds.
     * @return int
     */
    private static function get_friendly_duration($duration_milliseconds): string {
        if ($duration_milliseconds > (60000 * 60)) {
            return gmdate('H:i:s', $duration_milliseconds / 1000);
        }

        return gmdate('i:s', $duration_milliseconds / 1000);
    }

    /**
     * Get relative time from Zoom video time string.
     * @param mixed $timestring - Zoom video time string (format yyyy-MM-ddTHH:mm:ssZ)
     * @return string
     */
    private static function get_relative_time($timestring): string {
        $timeago = ['year', 'month', 'day', 'hour', 'minute', 'second'];
        $format = '%y,%m,%d,%h,%i,%s';

        $now = \core\di::get(\core\clock::class)->now();
        $utctimezone = new DateTimeZone('UTC');
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $timestring, $utctimezone);
        $date_interval = $now->diff($date);
        $date_relative_array = explode(',', $date_interval->format($format));
        for ($i = 0; $i < 6; $i++) {
            if ($date_relative_array[$i] != 0) {
                $ago = $timeago[$i];
                if (intval($date_relative_array[$i] > 1)) {
                    $ago .= 's';
                }
                return "About {$date_relative_array[$i]} $ago ago";
            }
        }
        return '';
    }

    private static function get_share_scope($share_scope): string {
        $sharescopes = [
            'ANYONE' => 'share_scope_anyone',
            'SAME_ORGANIZATON' => 'share_scope_same_organization',
            'INVITED_MEMBERS_ONLY' => 'share_scope_invited_members_only',
            'PRIVATE' => 'share_scope_private'
        ];
        return $sharescopes[$share_scope] ?? 'share_scope_anyone'; //share scope cannot be empty, but sometimes is??
    }

    private static function get_video_ownership($useremail, $owneremail) {
        if ($useremail == $owneremail) {
            return get_string('owned_video', 'local_mymedia');
        }
        else {
            return get_string('shared_video', 'local_mymedia');
        }
    }
	
    private static function get_video_ownershipscope($useremail, $owneremail) {
        if ($useremail == $owneremail) {
            return 'owned_video';
        }
        else {
            return 'shared_video';
        }
    }
	
	private static function get_video_ownership_ico($useremail, $owneremail) {
        if ($useremail == $owneremail) {
            return '<i class="icon fa fa-user fa-fw"></i>';
        }
        else {
            return '<i class="icon fa fa-users fa-fw"></i>';
        }
    }
	
	private static function get_video_source($video_id) {
		global $DB;
		
		$record = $DB->get_record('ur_kaltura_zoom', ['clip_id' => $video_id]);
		
		//error_log('ZVM REC CHECK:'.$video_id);
		//error_log('ZVM or KM:'.print_r($record,1));
		
		$source = (!$record) ? 'ZM' : 'KM';
		
		return $source;	
	}
	
	private static function limit_text($text, $len) {
        if (strlen($text) < $len) {
            return $text;
        }
        $text_words = explode(' ', $text);
        $out = null;


        foreach ($text_words as $word) {
            if ((strlen($word) > $len) && $out == null) {

                return substr($word, 0, $len) . "...";
            }
            if ($out !== null && (strlen($out) + strlen($word)) > $len) {
                return $out . "...";
            }
            $out.=" " . $word;
        }
        return $out;
    }
}
