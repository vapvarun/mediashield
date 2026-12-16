/**
 * The ring that shows how far a viewer got, on Milestones and the Dashboard.
 *
 * @package MediaShield
 */

/**
 * Any percentage gets the colour of the tier at or below it, so a custom
 * milestone (90%) is never a blank ring (Basecamp 10585812528).
 *
 * @param {Object} props
 * @param {number} props.pct   Percent reached.
 * @param {string} props.title Optional tooltip, e.g. when it was reached.
 * @return {JSX.Element} Badge.
 */
const MilestoneBadge = ( { pct, title } ) => {
	const tier = pct >= 100 ? '100' : pct >= 75 ? '75' : pct >= 50 ? '50' : '25';

	return (
		<span className="mediashield-milestone-badge" title={ title }>
			<span className={ `mediashield-milestone-badge__ring mediashield-milestone-badge__ring--${ tier }` }>
				{ `${ pct }%` }
			</span>
		</span>
	);
};

export default MilestoneBadge;
