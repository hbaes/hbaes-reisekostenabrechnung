<?php
/**
 * Kleiner Dependency-Injection-Container mit Autowiring.
 *
 * @package HbaesReisekosten
 */

namespace Hbaes\Reisekosten;

use Closure;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;

// Direkten Aufruf der Datei verhindern.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Erzeugt Objekte und ihre Abhängigkeiten.
 *
 * Konstruktor-Parameter mit Klassentyp werden rekursiv aufgelöst. Jede Klasse gibt es nur einmal
 * (geteilte Instanz). Für Objekte, die nicht per Reflection entstehen können (z. B. das globale $wpdb),
 * gibt es Fabriken.
 */
final class Container {

	/**
	 * Bereits erzeugte Objekte (Klasse => Objekt).
	 *
	 * @var array<class-string, object>
	 */
	private array $instanzen = array();

	/**
	 * Fabriken (Klasse => Closure, die das Objekt erzeugt).
	 *
	 * @var array<class-string, Closure>
	 */
	private array $fabriken = array();

	/**
	 * Klassen, die gerade erzeugt werden (Schutz gegen zyklische Abhängigkeiten).
	 *
	 * @var array<class-string, true>
	 */
	private array $in_arbeit = array();

	/**
	 * Hinterlegt eine Fabrik für eine Klasse.
	 *
	 * @param class-string $klasse Klasse.
	 * @param Closure      $fabrik Erhält den Container, liefert das Objekt.
	 */
	public function fabrik( string $klasse, Closure $fabrik ): void {
		$this->fabriken[ $klasse ] = $fabrik;
		unset( $this->instanzen[ $klasse ] );
	}

	/**
	 * Hinterlegt ein fertiges Objekt (z. B. einen Ersatz in Tests).
	 *
	 * @param class-string $klasse Klasse.
	 * @param object       $objekt Objekt.
	 */
	public function setzen( string $klasse, object $objekt ): void {
		$this->instanzen[ $klasse ] = $objekt;
	}

	/**
	 * Liefert das Objekt einer Klasse und erzeugt es beim ersten Aufruf.
	 *
	 * @template T of object
	 * @param class-string<T> $klasse Klasse.
	 * @return T
	 * @throws LogicException Bei zyklischen oder nicht auflösbaren Abhängigkeiten.
	 */
	public function holen( string $klasse ): object {
		if ( isset( $this->instanzen[ $klasse ] ) ) {
			return $this->instanzen[ $klasse ];
		}

		if ( isset( $this->in_arbeit[ $klasse ] ) ) {
			throw new LogicException( esc_html( 'Zyklische Abhängigkeit: ' . implode( ' -> ', array_keys( $this->in_arbeit ) ) . ' -> ' . $klasse ) );
		}

		$this->in_arbeit[ $klasse ] = true;
		try {
			$objekt = isset( $this->fabriken[ $klasse ] ) ? ( $this->fabriken[ $klasse ] )( $this ) : $this->erzeugen( $klasse );
		} finally {
			unset( $this->in_arbeit[ $klasse ] );
		}

		$this->instanzen[ $klasse ] = $objekt;

		return $objekt;
	}

	/**
	 * Erzeugt ein Objekt per Reflection und löst die Konstruktor-Parameter auf.
	 *
	 * @param class-string $klasse Klasse.
	 * @return object
	 * @throws LogicException Wenn ein Parameter keinen Klassentyp und keinen Standardwert hat.
	 */
	private function erzeugen( string $klasse ): object {
		$reflection = new ReflectionClass( $klasse );
		if ( ! $reflection->isInstantiable() ) {
			throw new LogicException( esc_html( 'Klasse kann nicht erzeugt werden: ' . $klasse ) );
		}

		$konstruktor = $reflection->getConstructor();
		if ( null === $konstruktor ) {
			return new $klasse();
		}

		$argumente = array();
		foreach ( $konstruktor->getParameters() as $parameter ) {
			$typ = $parameter->getType();
			if ( $typ instanceof ReflectionNamedType && ! $typ->isBuiltin() ) {
				$argumente[] = $this->holen( $typ->getName() );
			} elseif ( $parameter->isDefaultValueAvailable() ) {
				$argumente[] = $parameter->getDefaultValue();
			} else {
				throw new LogicException( esc_html( sprintf( 'Parameter $%s von %s ist nicht auflösbar.', $parameter->getName(), $klasse ) ) );
			}
		}

		return $reflection->newInstanceArgs( $argumente );
	}
}
