<?php

namespace MediaWiki\Extension\OpenProject;

use Wikimedia\ParamValidator\ParamValidator;

/**
 * API module providing the options for the "create work package" form
 */
class ApiOpenProjectMeta extends ApiOpenProjectBase {

	/* Limit the projects to $wgOpenProjectProjects if set (numeric IDs or identifiers) and sort them alphabetically.
	 * Entries are either 'project' or 'project' => 'URL' (see Hooks::getProjectHref).
	 * Note: wanting to set custom urls makes it a filter for task creation, so list all projects in $wgOpenProjectProjects, not just those with a custom URL.
	 */
	protected static function filterProjects( $collection ) {
		$allowed = [];
		foreach( $GLOBALS['wgOpenProjectProjects'] ?? [] as $key => $value ) {
			$allowed[] = strtolower( (string)( is_string( $key ) ? $key : $value ) );
		}
		$projects = [];
		foreach( $collection->_embedded->elements ?? [] as $element ) {
			if( $allowed && !in_array( (string)$element->id, $allowed, true )
				&& !in_array( strtolower( $element->identifier ?? '' ), $allowed, true ) ) {
				continue;
			}
			$projects[] = [ 'id' => (int)$element->id, 'name' => $element->name ];
		}
		usort( $projects, function( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		} );
		return $projects;
	}

	public function execute() {
		$this->checkUser();

		$id = $this->getParameter( 'id' );
		if( $this->getParameter( 'mode' ) === 'projects' ) {
			$projects = $this->call( 'GET', 'projects', [ 'pageSize' => 1000 ], null, true );
			$me = $this->call( 'GET', 'users/me', [], null, true );
			$result = [
				'projects' => self::filterProjects( $projects ),
				'me' => (int)$me->id,
				'meName' => $me->name,
			];
		} else {
			if( !$id ) {
				$this->dieWithError( [ 'apierror-missingparam', 'id' ], 'missingparam' );
			}
			$versions = $this->call( 'GET', 'projects/' . $id . '/versions', [], null, true );
			$assignees = $this->call( 'GET', 'projects/' . $id . '/available_assignees', [ 'pageSize' => 1000 ], null, true );
			$me = $this->call( 'GET', 'users/me', [], null, true );

			$open_versions = [];
			foreach( $versions->_embedded->elements ?? [] as $version ) {
				if( $version->status === 'open' ) {
					$open_versions[] = [ 'id' => (int)$version->id, 'name' => $version->name ];
				}
			}

			$result = [
				'versions' => $open_versions,
				'assignees' => self::idNameList( $assignees ),
				'me' => (int)$me->id,
				'meName' => $me->name,
			];
		}
		$priorities = $this->getPriorities();
		$result['priorities'] = array_map( function( $p ) {
			return [ 'id' => $p['id'], 'name' => $p['name'] ];
		}, $priorities );
		foreach( $priorities as $p ) {
			if( $p['level'] === 'normal' ) {
				$result['defaultPriority'] = $p['id'];
			}
		}
		$result['defaultType'] = (int)( $GLOBALS['wgOpenProjectDefaultTypeID'] ?? 0 );
		$result['defaultEstimatedHours'] = $GLOBALS['wgOpenProjectDefaultEstimatedHours'] ?? 1;

		$this->getResult()->addValue( null, $this->getModuleName(), $result );
	}

	public function getAllowedParams() {
		return [
			'mode' => [
				ParamValidator::PARAM_TYPE => [ 'projects', 'project' ],
				ParamValidator::PARAM_REQUIRED => true,
			],
			'id' => [
				ParamValidator::PARAM_TYPE => 'integer',
			],
		];
	}

	protected function getExamplesMessages() {
		return [
			'action=openproject-meta&mode=projects'
				=> 'apihelp-openproject-meta-example-1',
			'action=openproject-meta&mode=project&id=1'
				=> 'apihelp-openproject-meta-example-2',
		];
	}
}
