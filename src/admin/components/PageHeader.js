/**
 * Title row of a screen, with the app's mark and optional actions on the right.
 *
 * @param {Object}  props
 * @param {string}  props.title    Screen title.
 * @param {string}  props.subtitle One line under the title.
 * @param {Element} props.actions  Buttons on the right.
 */
export default function PageHeader( { title, subtitle, actions } ) {
	return (
		<div className="tryon-virtual-header">
			<div className="tryon-virtual-header__titles">
				<h1 className="tryon-virtual-header__title">
					<img className="tryon-virtual-mark" src={ window.tryonVirtual.urls.icon } alt="" width="32" height="32" />
					{ title }
				</h1>
				{ subtitle && <p className="tryon-virtual-header__subtitle">{ subtitle }</p> }
			</div>
			{ actions && <div className="tryon-virtual-header__actions">{ actions }</div> }
		</div>
	);
}
