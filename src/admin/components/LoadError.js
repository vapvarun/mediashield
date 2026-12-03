/**
 * A screen's load failed: the calm sentence plus Try again, so the owner
 * recovers in place instead of reloading the page (Basecamp 10573079081).
 *
 * @package MediaShield
 */
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * @param {Object}   props
 * @param {string}   props.message The words from window.mediashieldRequest.message().
 * @param {Function} props.onRetry Runs the load again.
 */
const LoadError = ( { message, onRetry } ) => (
	<div className="mediashield-notice mediashield-notice--error" role="alert">
		{ message }{ ' ' }
		<Button variant="secondary" onClick={ onRetry }>
			{ __( 'Try again', 'mediashield' ) }
		</Button>
	</div>
);

export default LoadError;
