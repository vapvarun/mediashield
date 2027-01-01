<?php
/**
 * Demo content: free films by the Blender Foundation, on YouTube. Their stills are in assets/demo/
 * (CC BY 3.0, Spring CC BY 4.0, see Credits in readme.txt).
 *
 * @package MediaShield\Demo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// still: file in assets/demo/; youtube: ID; duration: seconds; share: how much of the views it gets, the most watched first in the reports.
return array(
	'videos'    => array(
		array(
			'title'    => 'Big Buck Bunny',
			'text'     => __( 'A short open movie by the Blender Foundation, used here to show a protected video with watch tracking.', 'mediashield' ),
			'still'    => 'big-buck-bunny',
			'youtube'  => 'aqz-KE-bpKQ',
			'duration' => 635,
			'share'    => 4,
		),
		array(
			'title'    => 'Sintel',
			'text'     => __( 'An open movie about a girl searching for her dragon. Try the protection levels on a longer video.', 'mediashield' ),
			'still'    => 'sintel',
			'youtube'  => 'eRsGyueVLvQ',
			'duration' => 888,
			'share'    => 3,
		),
		array(
			'title'    => 'Tears of Steel',
			'text'     => __( 'A live action and visual effects open movie, good for looking at watch milestones.', 'mediashield' ),
			'still'    => 'tears-of-steel',
			'youtube'  => 'R6MlUcmOul8',
			'duration' => 734,
			'share'    => 2,
		),
		array(
			'title'    => 'Spring',
			'text'     => __( 'A short animated open movie about a shepherd girl and her dog.', 'mediashield' ),
			'still'    => 'spring',
			'youtube'  => 'WhWc3b3KhnY',
			'duration' => 464,
			'share'    => 1,
		),
	),
	'playlists' => array(
		array(
			'title' => __( 'Open movies', 'mediashield' ),
			'text'  => __( 'Short films that everyone may watch and share.', 'mediashield' ),
		),
	),
);
