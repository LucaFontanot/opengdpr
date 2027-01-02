<?php
/**
 * Legal date arithmetic: calendar months, calendar days and the rule that a
 * period ending on a weekend or public holiday runs until the next working day
 * (Reg. 1182/71, art. 3(4)). All values stored in the database are UTC.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Liberonda_Privacy_Request_Dates {

	const HOLIDAYS_IT = array( '01-01', '01-06', '04-25', '05-01', '06-02', '08-15', '10-04', '11-01', '12-08', '12-25', '12-26' );

	/** Holidays shared by every country we may meet; national ones can be added with the filter. */
	const HOLIDAYS_COMMON = array( '01-01', '12-25' );

	/**
	 * Same day $months later; when that day does not exist, the last day of the month.
	 *
	 * @param string $utc MySQL datetime in UTC.
	 * @return string End of the last day, MySQL datetime in UTC.
	 */
	public static function add_months( $utc, $months ) {
		$start  = self::local( $utc );
		$target = $start->modify( 'first day of this month' )->modify( '+' . (int) $months . ' months' );
		$day    = min( (int) $start->format( 'j' ), (int) $target->format( 't' ) );
		return self::close( $target->setDate( (int) $target->format( 'Y' ), (int) $target->format( 'n' ), $day ) );
	}

	/** $days calendar days later; the first day is not counted. */
	public static function add_days( $utc, $days ) {
		return self::close( self::local( $utc )->modify( '+' . (int) $days . ' days' ) );
	}

	private static function local( $utc ) {
		return ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() );
	}

	private static function close( DateTimeImmutable $day ) {
		while ( (int) $day->format( 'N' ) > 5 || self::is_holiday( $day ) ) {
			$day = $day->modify( '+1 day' );
		}
		return $day->setTime( 23, 59, 59 )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	public static function is_holiday( DateTimeImmutable $day ) {
		$country = strtoupper( (string) Liberonda_Privacy_Settings::get( 'profile', 'country' ) );
		$year    = (int) $day->format( 'Y' );
		$list    = self::HOLIDAYS_COMMON;
		if ( 'IT' === $country ) {
			$list   = self::HOLIDAYS_IT;
			$list[] = self::easter( $year )->modify( '+1 day' )->format( 'm-d' );
		}
		/** Public holidays of a year as 'mm-dd'. */
		$list = (array) apply_filters( 'liberonda_privacy_public_holidays', $list, $country, $year );
		return in_array( $day->format( 'm-d' ), $list, true );
	}

	/** Gregorian Easter Sunday; the calendar extension is not always installed. */
	public static function easter( $year ) {
		$a = $year % 19;
		$b = intdiv( $year, 100 );
		$c = $year % 100;
		$h = ( 19 * $a + $b - intdiv( $b, 4 ) - intdiv( $b - intdiv( $b + 8, 25 ) + 1, 3 ) + 15 ) % 30;
		$l = ( 32 + 2 * ( $b % 4 ) + 2 * intdiv( $c, 4 ) - $h - $c % 4 ) % 7;
		$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
		$n = $h + $l - 7 * $m + 114;
		return new DateTimeImmutable( sprintf( '%04d-%02d-%02d', $year, intdiv( $n, 31 ), $n % 31 + 1 ), wp_timezone() );
	}

	/** A date as people write it in the given language; with the time zone when a time is asked. */
	public static function format( $utc, $locale = '', $time = false ) {
		$date   = self::local( $utc );
		$locale = $locale ? $locale : Liberonda_Privacy_Languages::current();
		$day    = 'it' === Liberonda_Privacy_Language::code( $locale ) ? $date->format( 'd/m/Y' ) : Liberonda_Privacy_Language::date( $date, $locale );
		return $day . ( $time ? $date->format( ', H:i:s (T)' ) : '' );
	}

	public static function iso( $utc ) {
		return $utc ? str_replace( ' ', 'T', $utc ) . 'Z' : null;
	}

	/** Whole days from today to a date; negative when it has passed. */
	public static function days_left( $utc ) {
		$today = new DateTimeImmutable( 'today', wp_timezone() );
		return (int) $today->diff( self::local( $utc )->setTime( 0, 0 ) )->format( '%r%a' );
	}
}
