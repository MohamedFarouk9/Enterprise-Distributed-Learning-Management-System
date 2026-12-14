<?php

declare(strict_types=1);

namespace Modules\Governance\Domain\Enums;

enum FeatureFlagKey: string
{
    case AiGlobalEnabled = 'ai.global_enabled';
    case AiTutorChat = 'ai.tutor_chat';
    case AiAutoTranscription = 'ai.auto_transcription';
    case AiQuizGeneration = 'ai.quiz_generation';
    case AiAuthoringAssistant = 'ai.authoring_assistant';
    case AiSemanticRecommendations = 'ai.semantic_recommendations';

    public function label(): string
    {
        return match ($this) {
            self::AiGlobalEnabled => 'Global AI Master Kill-Switch',
            self::AiTutorChat => 'AI Tutor Chat (RAG + Streaming)',
            self::AiAutoTranscription => 'Auto Video Transcription',
            self::AiQuizGeneration => 'AI Quiz & Summary Generation',
            self::AiAuthoringAssistant => 'AI Course Authoring Assistant',
            self::AiSemanticRecommendations => 'Semantic Course Recommendations',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::AiGlobalEnabled => 'Master circuit switch for all AI capabilities across Laravel, FastAPI, and Next.js. Turning this off disables every child AI feature immediately.',
            self::AiTutorChat => 'Enables RAG-powered student Q&A chat with clickable video timestamp citations.',
            self::AiAutoTranscription => 'Enables automatic speech-to-text transcription when instructor videos finish transcoding.',
            self::AiQuizGeneration => 'Enables automated quiz questions and lesson summaries from course transcripts.',
            self::AiAuthoringAssistant => 'Enables AI-assisted syllabus, outline, and description drafting for instructors.',
            self::AiSemanticRecommendations => 'Enables vector-similarity course and skill recommendations alongside the Neo4j graph.',
        };
    }

    public function parentKey(): ?self
    {
        return match ($this) {
            self::AiGlobalEnabled => null,
            default => self::AiGlobalEnabled,
        };
    }
}
